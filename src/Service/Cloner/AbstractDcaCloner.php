<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Service\Cloner;

use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Translation\TranslatorInterface;
use Webwerkwien\ContaoAiCoreBundle\Service\Copier\CopyLabel;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\DcaCallbacks;
use Webwerkwien\ContaoAiCoreBundle\Service\VersionManager;

/**
 * A cloner for a record and its direct children, copied the way Contao copies them.
 *
 * Added in v1.8.0 for forms, newsletter channels, modules and layouts. Unlike the
 * older cloners it never goes through the model layer: rows are read and written
 * over DBAL as `DC_Table::copy()` does (see CopiesSourceRows for why the model layer
 * corrupts `tinyint` values), and what Contao does not copy is read from the DCA
 * (DcaCopyReset) instead of being listed per table.
 *
 * One deliberate difference: `DC_Table::copy()` takes only the root's columns that have a
 * DCA field, so an orphaned column gets its SQL default; this copies every stored column,
 * as `copyChildren()` does for children. Dropping columns by the DCA would empty a record
 * whenever its DCA failed to load.
 *
 * What stays as in the source: every reference. A cloned module still points at the
 * same pages, a cloned layout at the same modules. The answer names those fields in
 * `references`, so a caller cloning for another language knows what to adjust with
 * the update commands.
 */
abstract class AbstractDcaCloner implements EntityClonerInterface
{
    use CopiesSourceRows;
    use FiltersModifications;
    use GeneratesUniqueAlias;

    /** Input types whose value points at another record or a file. */
    private const REFERENCE_INPUT_TYPES = ['pageTree', 'fileTree', 'picker', 'moduleWizard', 'rootPageDependentSelect'];

    private const NULL_UUID = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0";

    protected readonly CopyLabel $copyLabel;

    public function __construct(
        protected readonly Connection $connection,
        protected readonly ContaoFramework $framework,
        protected readonly VersionManager $versionManager,
        protected readonly ?DcaCallbacks $dcaCallbacks = null,
        ?TranslatorInterface $translator = null,
    ) {
        $this->copyLabel = new CopyLabel($framework, $translator);
    }

    /** The table of the cloned record. */
    abstract protected function table(): string;

    /** The field that names the record; the only one `--modifications` may set. */
    abstract protected function nameField(): string;

    /**
     * Child tables copied along, in this order. The first one is what `count` counts.
     *
     * @param array<string, mixed> $options
     *
     * @return list<string>
     */
    protected function childTables(array $options): array
    {
        return [];
    }

    /**
     * Values derived anew for a copied row, after the reset, e.g. a unique alias.
     *
     * @param array<string, mixed> $row the row about to be written
     *
     * @return array<string, mixed>
     */
    protected function derivedValues(string $table, array $row): array
    {
        return [];
    }

    /** Whether copied rows of $table get a first version. */
    protected function versionsFor(string $table): bool
    {
        return true;
    }

    /**
     * Additional keys for the answer.
     *
     * @param array<string, mixed> $options
     *
     * @return array{recipients_copied?: bool}
     */
    protected function extraResult(array $options): array
    {
        return [];
    }

    public function supports(string $table): bool
    {
        return $this->table() === $table;
    }

    /**
     * @return array{id: int, table: string, count: int, children?: array<string, int>, not_copied: list<string>, references: list<string>, ignored_modifications: list<string>, recipients_copied?: bool}
     */
    public function clone(int $sourceId, array $modifications, string $operator, array $options = []): array
    {
        $this->framework->initialize();

        $table     = $this->table();
        $nameField = $this->nameField();
        $source    = $this->fetchSourceRow($table, $sourceId);

        ['accepted' => $accepted, 'ignored' => $ignored] = $this->partitionModifications($modifications, [$nameField], $table);

        // A name the caller gives may not be empty: the back end refuses one
        // (`mandatory`), and a clone writes past the form. Without one, the source's
        // name with the copy mark, as Contao's copy sets it; an empty source name stays
        // empty, as there (`!empty()` in DC_Table::copy()).
        if (\array_key_exists($nameField, $accepted)) {
            $name = trim((string) $accepted[$nameField]);

            if ('' === $name) {
                throw new \InvalidArgumentException(\sprintf('"%s" darf nicht leer sein.', $nameField));
            }
        } else {
            $name = $this->copyLabel->mark((string) ($source[$nameField] ?? ''), $operator);
        }

        return $this->connection->transactional(function () use ($table, $nameField, $name, $source, $sourceId, $ignored, $operator, $options): array {
            ['id' => $newId, 'row' => $clone] = $this->insertCopy($table, $source, [$nameField => $name]);
            $this->firstVersion($table, $newId, $operator);

            $children = [];
            foreach ($this->childTables($options) as $childTable) {
                $children[$childTable] = 0;

                foreach ($this->childRows($childTable, $sourceId) as $row) {
                    ['id' => $newChildId] = $this->insertCopy($childTable, $row, ['pid' => $newId]);
                    $this->firstVersion($childTable, $newChildId, $operator);
                    // As DC_Table::copyChildren(): oncopy per child, the root last.
                    $this->dcaCallbacks?->copy($childTable, $newChildId, (int) $row['id']);
                    ++$children[$childTable];
                }
            }

            $this->dcaCallbacks?->copy($table, $newId, $sourceId);

            // `children` only where there are child tables: an empty PHP array encodes as
            // a JSON list, the filled one as an object — one key, two types for a caller.
            return [
                'id'       => $newId,
                'table'    => $table,
                'count'    => (int) (array_values($children)[0] ?? 0),
            ] + ([] !== $children ? ['children' => $children] : []) + [
                // What Contao's copy does not take along either, where the source had a value.
                'not_copied' => $this->notCopied($source, $clone, $nameField),
                'references' => $this->references($table, $clone),
                // Overrides this cloner refused. Empty on a clean call; never omitted.
                'ignored_modifications' => $ignored,
            ] + $this->extraResult($options);
        });
    }

    /**
     * Write a copy of $row: reset as Contao does, then $overrides, then derived values.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $overrides
     *
     * @return array{id: int, row: array<string, mixed>}
     */
    protected function insertCopy(string $table, array $row, array $overrides): array
    {
        unset($row['id']);

        $row = array_replace($row, DcaCopyReset::values($row, $this->fields($table)));
        $row['tstamp'] = time();
        $row = array_replace($row, $overrides);
        $row = array_replace($row, $this->derivedValues($table, $row));

        // Quoted: tl_layout has a column `rows`, a reserved word since MySQL 8.0.2.
        // Booleans as integers: DBAL binds untyped values as strings, and `false` would
        // arrive as '' — which a tinyint column refuses in strict SQL mode (the empty
        // value of a boolean field is `false`, see Widget::getEmptyValueByFieldType()).
        $data = [];
        foreach ($row as $column => $value) {
            $data[$this->connection->quoteIdentifier((string) $column)] = \is_bool($value) ? (int) $value : $value;
        }

        $this->connection->insert($this->connection->quoteIdentifier($table), $data);

        return ['id' => (int) $this->connection->lastInsertId(), 'row' => $row];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function childRows(string $table, int $pid): array
    {
        $order = isset($this->fields($table)['sorting']) ? 'sorting, id' : 'id';

        return $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . $this->connection->quoteIdentifier($table) . ' WHERE pid = ? ORDER BY ' . $order,
            [$pid],
        );
    }

    protected function firstVersion(string $table, int $id, string $operator): void
    {
        if ($this->versionsFor($table)) {
            $this->versionManager->createInitialVersion($table, $id, $operator);
        }
    }

    /**
     * @param array<string, mixed> $source
     * @param array<string, mixed> $clone
     *
     * @return list<string>
     */
    protected function notCopied(array $source, array $clone, string $nameField): array
    {
        $fields = [];

        foreach (array_keys(DcaCopyReset::values($source, $this->fields($this->table()))) as $field) {
            if ($field !== $nameField && !self::isEmpty($source[$field] ?? null) && (string) $source[$field] !== (string) ($clone[$field] ?? '')) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * The fields of the clone that point at other records or files and have a value.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    protected function references(string $table, array $row): array
    {
        $references = [];

        foreach ($this->fields($table) as $field => $definition) {
            if ('pid' === $field || !\is_array($definition) || self::isEmpty($row[$field] ?? null)) {
                continue;
            }

            if (isset($definition['foreignKey']) || isset($definition['relation'])
                || \in_array($definition['inputType'] ?? null, self::REFERENCE_INPUT_TYPES, true)
                || self::namesModule((string) $field, $definition)) {
                $references[] = (string) $field;
            }
        }

        return $references;
    }

    /**
     * A field that names a module: a `relation`/`foreignKey` to tl_module, or a field
     * named `…readerModule`. The name rule is there because the news bundle declares
     * `news_readerModule` with neither (Contao 5.7), while events and FAQ declare a
     * relation; going by the DCA alone left the news list's reader out of `references`
     * (v1.9.1) — the one the caller then never repointed.
     *
     * @param array<string, mixed> $definition
     */
    protected static function namesModule(string $field, array $definition): bool
    {
        return 'tl_module' === ($definition['relation']['table'] ?? null)
            || str_starts_with((string) ($definition['foreignKey'] ?? ''), 'tl_module.')
            || str_ends_with($field, 'readerModule');
    }

    /**
     * @return array<string, mixed>
     */
    protected function fields(string $table): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            $this->framework->getAdapter(Controller::class)->loadDataContainer($table);
        }

        $fields = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];

        return \is_array($fields) ? $fields : [];
    }

    /**
     * A binary(16) file reference of sixteen zero bytes is Contao's "no file" too: a
     * module never pointed at a folder carries it in `reg_homeDir`, and counting it
     * listed that field as a reference on every module (v1.9.1).
     */
    protected static function isEmpty(mixed $value): bool
    {
        return null === $value || '' === $value || '0' === $value || 0 === $value || 'a:0:{}' === $value
            || self::NULL_UUID === $value;
    }
}
