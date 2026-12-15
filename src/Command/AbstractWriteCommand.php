<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Command;

use Contao\Controller;
use Contao\Database;
use Contao\Model;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\StringUtil;
use Contao\Validator;
use Contao\Widget;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Service\Attribute\Required;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\ContaoAlias;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\InputEncoding;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\OptionsResolver;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\RecordDataContainer;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\StructuredFields;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\VirtualFields;
use Webwerkwien\ContaoAiCoreBundle\Service\Sorting;
use Webwerkwien\ContaoAiCoreBundle\Service\SystemLog;
use Webwerkwien\ContaoAiCoreBundle\Service\VersionManager;
use Webwerkwien\ContaoAiCoreBundle\Service\Writer\RecordWriterInterface;

abstract class AbstractWriteCommand extends Command
{
    use InvalidatesCacheTags;
    use JsonErrorBoundary;
    use ReadsDcaOptions;

    protected InputInterface $input;
    protected OutputInterface $output;
    protected VersionManager $versionManager;
    protected LoggerInterface $logger;

    /**
     * Nullable on purpose: the command tests construct commands by hand, without
     * a container. In the container it is always injected (see setSystemLog).
     */
    protected ?SystemLog $systemLog = null;

    #[Required]
    public function setVersionManager(VersionManager $versionManager): void
    {
        $this->versionManager = $versionManager;
    }

    #[Required]
    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    #[Required]
    public function setSystemLog(SystemLog $systemLog): void
    {
        $this->systemLog = $systemLog;
    }

    /**
     * Fields set on purpose — `--set`, or the field a dedicated command writes. Their
     * save_callbacks run even where the palette built on the console does not show
     * them; see DcaCallbacks::save() (v1.4.0).
     *
     * @var list<string>
     */
    protected array $requestedFields = [];

    /**
     * For the transaction around a create (CreatesRecord); nullable like the others,
     * a hand-built command runs without one.
     */
    protected ?Connection $transactionConnection = null;

    #[Required]
    public function setTransactionConnection(Connection $connection): void
    {
        $this->transactionConnection = $connection;
    }

    /**
     * The context for a line this command writes to one of Contao's own channels.
     *
     * Without it, a line written on the console is labelled FE / N/A: Contao's
     * processor fills the columns from the request, and there is none. Empty
     * without a SystemLog, as in the hand-built command tests.
     *
     * @return array{contao?: \Contao\CoreBundle\Monolog\ContaoContext}
     */
    protected function logContext(string $action): array
    {
        return null === $this->systemLog
            ? []
            : ['contao' => $this->systemLog->context((string) $this->getName(), $this->resolveOperator(), $action)];
    }

    /**
     * Where a record is actually written. Nullable for the same reason as
     * $systemLog: the command tests construct commands by hand, without a
     * container. See RecordWriterInterface for why the write path sits behind
     * an interface rather than in these commands.
     */
    protected ?RecordWriterInterface $recordWriter = null;

    #[Required]
    public function setRecordWriter(RecordWriterInterface $recordWriter): void
    {
        $this->recordWriter = $recordWriter;
    }

    /**
     * The writer, or a message that says what to do about its absence.
     *
     * In the container it is always injected. It can only be missing in a test
     * that builds a command by hand — and no test reached this point when the
     * writer was introduced, because they all exercise error paths that return
     * before anything is written. The first one that does exercise a successful
     * write should get this sentence rather than a null-pointer.
     */
    protected function writer(): RecordWriterInterface
    {
        return $this->recordWriter ?? throw new \LogicException(\sprintf(
            'No RecordWriter on %s. The container injects it via #[Required]; a test '
            . 'constructing this command by hand must call setRecordWriter() — with a real '
            . 'ModelWriter if it asserts a successful write, since a bare mock returns null '
            . 'and would read as "record not found".',
            static::class,
        ));
    }

    private ?InputEncoding $inputEncoding = null;

    /**
     * For a test that has to decide the Contao major version; the command reads
     * the installed one otherwise.
     */
    public function setInputEncoding(InputEncoding $inputEncoding): void
    {
        $this->inputEncoding = $inputEncoding;
    }

    protected function inputEncoding(): InputEncoding
    {
        return $this->inputEncoding ??= new InputEncoding();
    }

    protected function configure(): void
    {
        $this->addOption(
            'set', null,
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Field=value pairs, e.g. --set email=foo@bar.com',
            []
        );
        $this->addOption(
            'operator', null,
            InputOption::VALUE_REQUIRED,
            'Acting user identifier for the audit log. Backend integrations pass the '
            . 'Contao username here so audit/version rows attribute changes correctly. '
            . 'When omitted, falls back to $_SERVER[USER] (CLI operator).',
            ''
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->input  = $input;
        $this->output = $output;

        // A command is a service: in the back-end chat one instance serves every run
        // of the request. Nothing of a previous run — a refused one above all — may
        // reach this one's answer or its callbacks (the second `page create` once
        // reported the first one's earlier versions).
        $this->deferredSaveFields = [];
        $this->earlierVersions    = [];
        $this->aliasWarning       = null;
        $this->routeConflicts     = [];
        $this->inputEncoding()->drainSanitized();
        $this->forgetEarlierReports();

        $fields = $this->parseSetOptions($input->getOption('set'));

        // Their save_callbacks run whatever the palette on the console shows (v1.4.0).
        $this->requestedFields = array_map('strval', array_keys($fields));

        // A create runs in one transaction: a refusing oncreate/onsubmit callback must
        // not leave the record behind (v1.4.0). Only creates — an update of many
        // records keeps the ones that succeeded, and an outer transaction would take
        // them all down with the first refusal.
        if ($this instanceof CreatesRecord && null !== $this->transactionConnection) {
            $connection = $this->transactionConnection;

            return $this->guarded($output, fn (): int => $connection->transactional(fn (): int => $this->doExecute($fields)), $this->callbackMessages(...));
        }

        return $this->guarded($output, fn (): int => $this->doExecute($fields), $this->callbackMessages(...));
    }

    abstract protected function doExecute(array $fields): int;

    public function parseSetOptions(array $setOptions): array
    {
        $result = [];
        foreach ($setOptions as $pair) {
            $pos = strpos($pair, '=');
            if ($pos === false) {
                continue;
            }
            $key = substr($pair, 0, $pos);
            $val = substr($pair, $pos + 1);
            if ($key !== '') {
                $result[$key] = $val;
            }
        }
        return $result;
    }

    /**
     * Called by every create command right after its record is saved, which makes
     * it the one place all creates pass once the record exists — so the cache is
     * invalidated here too. CacheInvalidationAfterCreateTest keeps "save first"
     * true for every *CreateCommand.
     */
    /**
     * Columns that address the row itself, refused on every table and in every
     * command — lower case, see refuseIdentityFields().
     */
    private const IDENTITY_FIELDS = ['id', 'tstamp'];

    /** @var array<string, int> versions found under a created record's ID, per `table.id` */
    private array $earlierVersions = [];

    /** Why a generated alias did not come from Contao's callback, see resolveAlias(). */
    private ?string $aliasWarning = null;

    /**
     * Pages whose URL may collide with a written page, reported as Contao's back end does.
     *
     * @var list<array{id: int, title: string, alias: string, path: string}>
     */
    protected array $routeConflicts = [];

    /**
     * The route conflicts collected so far, and forget them.
     *
     * @return list<array{id: int, title: string, alias: string, path: string}>
     */
    protected function takeRouteConflicts(): array
    {
        $conflicts            = $this->routeConflicts;
        $this->routeConflicts = [];

        return $conflicts;
    }

    /**
     * Before a write that does not go through the record writer: keep the state being
     * replaced if the record has no version yet (Contao's `initialize()`, v1.4.0).
     */
    protected function initializeVersion(string $table, int $id): void
    {
        $this->versionManager->initialize($table, $id);
    }

    /**
     * After a write: version the new state.
     *
     * @param bool $created true right after creating the record: its first version is
     *                      marked, so versions of an earlier record with the same ID can
     *                      be told apart (v0.16.0, RecordIdReuseTest)
     */
    protected function createVersion(string $table, int $id, bool $created = false): void
    {
        if ($created) {
            // DC_Table runs oncreate after the INSERT, then the mask's save_callbacks
            // and onsubmit when it is saved — for a record created complete, all now,
            // before its first version (v1.4.0). Every create passes here once its
            // record exists.
            $this->dcaCallbacks?->create($table, $id);
            $this->runDeferredSaveCallbacks($table, $id);
            $this->dcaCallbacks?->submit($table, $id);

            $earlier = $this->versionManager->createInitialVersion($table, $id, $this->resolveOperator());

            if ($earlier > 0) {
                $this->earlierVersions[$table . '.' . $id] = $earlier;
            }
        } else {
            $this->versionManager->createVersion($table, $id, $this->resolveOperator());
        }

        $this->cacheTags?->recordChanged($table, $id);
    }

    /**
     * Operator identifier for audit/version rows. Backend bundle passes the
     * Contao backend user via `--operator`; CLI invocations fall back to the
     * shell user — useful for distinguishing "ssh into prod" vs. "agent action".
     */
    protected function resolveOperator(): string
    {
        $explicit = (string) ($this->input->getOption('operator') ?? '');
        if ('' !== $explicit) {
            return $explicit;
        }
        return (string) ($_SERVER['USER'] ?? $_SERVER['USERNAME'] ?? 'cli-agent');
    }

    /**
     * Resolves the Contao user ID matching the current operator name. Used as
     * `$record->author` on create so audit/byline reflect the actual editor,
     * not the admin (id=1) the framework defaults to.
     *
     * Falls back to id=1 when the operator is empty (CLI), unknown to Contao,
     * or the user lookup fails — keeps existing CLI behaviour intact.
     */
    /**
     * Value for Contao's boolean columns (published, invisible, …).
     *
     * They are `tinyint NOT NULL`, so an empty string is not a falsy value but an
     * invalid one: a lax server coerces it to 0, a server running STRICT_ALL_TABLES
     * throws "Incorrect integer value: ''". That is how `page:publish <id> unpublish`
     * came to fail with a DriverException while publishing worked.
     */
    public function booleanFlag(bool $on): string
    {
        return $on ? '1' : '0';
    }

    protected function resolveAuthorId(): int
    {
        return $this->resolveOperatorUserId(1);
    }

    /**
     * Contao user ID behind the current operator name, or $fallback when the
     * operator is empty, unknown to Contao, or the lookup fails.
     *
     * The fallback differs by purpose: `author` on create wants id=1 so a byline
     * is never empty, while `tl_undo.pid` wants 0 — that column means "the backend
     * user who deleted this", and a plain CLI deletion had no backend user.
     */
    protected function resolveOperatorUserId(int $fallback): int
    {
        $user = $this->operatorUser();
        return $user ? (int) $user->id : $fallback;
    }

    /**
     * The Contao user whose name the operator gives, or null when there is none.
     *
     * @return object{id: int|string, language: string|null}|null
     */
    protected function operatorUser(): ?object
    {
        $name = $this->resolveOperator();
        if ('' === $name || !class_exists(\Contao\UserModel::class)) {
            return null;
        }
        return \Contao\UserModel::findOneBy('username', $name);
    }

    /**
     * Back-end language of the Contao user behind the current operator name, or
     * null when the operator is unknown to Contao or has no language set.
     *
     * Texts Contao writes into a record (the copy mark) come in the language of
     * the request; a console run has none, and Contao falls back to English.
     */
    protected function resolveOperatorLanguage(): ?string
    {
        $user     = $this->operatorUser();
        $language = $user ? (string) $user->language : '';
        return '' !== $language ? $language : null;
    }

    /**
     * Convert string UUID(s) into Contao's binary storage form for every
     * `fileTree` DCA field of the given table (e.g. tl_content.singleSRC,
     * tl_news.singleSRC, multiSRC/orderSRC).
     *
     * Contao references files by *binary* UUID; a raw UUID string written to
     * such a column never resolves to a file, so the image/enclosure stays
     * empty. This mirrors what the backend FileTree widget does on save, so a
     * record created/updated via CLI behaves identically to a backend one.
     * Values that are not a canonical UUID string are left untouched
     * (defensive against re-runs, empty values or already-binary input).
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    /**
     * Input types that store a serialized list without carrying `eval.multiple`.
     *
     * `cud` is the create/update/delete permission table on `tl_user_group`,
     * `chmod` the owner/group/world table on `tl_page` and `tl_files`. Both are
     * widgets whose whole purpose is a list, so Contao never sets the flag.
     */
    private const ARRAY_INPUT_TYPES = ['cud', 'chmod'];

    /**
     * Every conversion the write path owes a table, behind one name.
     *
     * 🎯 The point is not brevity — it is that forgetting becomes hard.
     * Both halves arrived one command at a time: `convertFileTreeFields()` in
     * v0.2.15, `convertMultipleFields()` in v0.2.18. Both times the create
     * commands were missed, because each one had to remember to call them.
     * Measured, not assumed: of eleven create commands that accept `--set`,
     * four converted fileTree values and exactly one converted multi-value
     * fields. The rest wrote a raw string into a serialized column and reported
     * success — the same silent shape as the bugs the two helpers fixed.
     *
     * CreateCommandConversionTest asserts that every create command taking
     * `--set` calls this, so the next one cannot quietly skip it.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    protected function convertFields(string $table, array $fields, ?int $excludeId = null): array
    {
        // First, and for every command: an inputUnit field becomes its
        // {value, unit} pair here. Until v0.11.0 only content create and layout
        // create did this, and every other create wrote the raw string — see
        // InputUnitCentralConversionTest. Before refuseUnknownFields() because
        // the companion "<field>_unit" key is not a column and is consumed here.
        // The checks below split the pair again (inputUnitHalves()).
        $fields = $this->convertInputUnitFields($table, $fields);
        // Fields read as arrays can be written back as JSON (v0.16.0).
        $fields = $this->convertJsonStructuredFields($table, $fields);

        // Before everything else, and for every table: the row's identity is not
        // a field. See refuseIdentityFields() for what happens when it is.
        $this->refuseIdentityFields($fields);
        $this->refuseUnknownFields($table, $fields);
        // Both on the raw input, before the conversions below turn UUIDs binary
        // and lists into serialized strings — a rule about what the caller
        // typed has to see what the caller typed.
        $this->refuseInvalidValues($table, $fields);
        // The widget's other limits (maxlength, nospace, …) — see there (v0.27.0).
        $this->refuseWidgetLimitViolations($table, $fields);
        // Also on the raw input, and for the same reason: `convertEmptyValues()`
        // below turns '' into false, which would hide the difference between a
        // deliberately empty value and a typo.
        $this->refuseInvalidBooleans($table, $fields);
        // Also on the raw input: a multi-value field arrives as "a,b,c" and is
        // serialized further down, so this is the last point at which the parts
        // are still readable as the caller typed them.
        $this->refuseInvalidOptions($table, $fields);
        // Also on the raw input: convertFileTreeFields() drops what is not a
        // UUID, so a half-wrong list would pass afterwards.
        $this->refuseInvalidFileTreeValues($table, $fields);
        $this->refuseTakenUniqueValues($table, $fields, $excludeId);
        // A child needs a parent that exists (v0.27.0). See there.
        $this->refuseMissingParent($table, $fields, $excludeId);
        // A custom template has to exist. Needs the element type, so the stored
        // record is merged in on an update. See CustomTemplateRefusalTest.
        if (\array_key_exists('customTpl', $fields)) {
            $this->refuseUnknownTemplates($table, $fields, $this->storedRow($table, $excludeId));
        }
        // A palette selector (`type` …) whose options come from a callback (v1.6.1).
        $this->refuseUnknownSelectorValues($table, $fields, $excludeId);

        $fields = $this->convertFileTreeFields($table, $fields);
        $fields = $this->convertOptionFields($table, $fields);
        $fields = $this->convertMultipleFields($table, $fields);

        // After the conversions, not before: `optionWizard` has a short form
        // that only becomes an array above. What is still not one now, no
        // conversion could make one — that is the silent case.
        $this->refuseUnstructuredValues($table, $fields);
        // On the values as they will be written (v0.28.0): the conversions above
        // have turned lists and UUIDs into their stored form, none of which is
        // the caller's text any more.
        $this->refuseNonNumericValues($table, $fields);

        // Last on purpose: the three above leave empty values alone, and this
        // one turns them into something that is no longer the empty string.
        $fields = $this->convertEmptyValues($table, $fields);

        // As the back end form stores them, before the save_callbacks see them —
        // where Widget::getPost() encodes. See InputEncoding. One place on
        // purpose: the length check and the `sanitized` report belong to it.
        $encoded = $this->inputEncoding()->encodeFields($table, $fields);
        $this->refuseEncodedLengthViolations($table, $fields, $encoded);
        $fields = $encoded;

        if (null === $this->dcaCallbacks) {
            return $fields;
        }

        // A create: the save_callbacks run once the record exists, in createVersion()
        // — DC_Table::create() inserts first and the mask saves the fields with the
        // record's ID. Run here, with ID 0 and no row, a callback that loads its
        // record found nothing: changelanguage's languageMain check refused a
        // legitimate `page create --set languageMain=…`.
        if (null === $excludeId && $this instanceof CreatesRecord) {
            $this->deferredSaveFields[$table] = $fields;

            return $fields;
        }

        // The fields' save_callbacks, on the values as they will be stored — where
        // DC_Table::save() runs them (v1.4.0).
        return $this->dcaCallbacks->save($table, (int) $excludeId, $fields, $this->storedRow($table, $excludeId), self::OWN_SAVE_PATHS[$table] ?? [], $this->requestedFields);
    }

    /**
     * Fields of a create whose save_callbacks wait for the record (see convertFields()).
     *
     * @var array<string, array<string, mixed>>
     */
    private array $deferredSaveFields = [];

    /**
     * The deferred save_callbacks of a create, with the record's ID and row. What a
     * callback changes is written back to the record and to the model instance the
     * command may still hold, so a later save() of that instance does not undo it.
     */
    private function runDeferredSaveCallbacks(string $table, int $id): void
    {
        if (null === $this->dcaCallbacks || !isset($this->deferredSaveFields[$table])) {
            return;
        }

        $fields = $this->deferredSaveFields[$table];
        unset($this->deferredSaveFields[$table]);

        $row   = $this->storedRow($table, $id);
        $saved = $this->dcaCallbacks->save($table, $id, $fields, $row, self::OWN_SAVE_PATHS[$table] ?? [], $this->requestedFields);
        // Then onbeforesubmit, as the saved mask runs it (v1.5.0): Contao's start/stop
        // check, an extension's derived fields. An update gets it in the record writer.
        $saved   = $this->dcaCallbacks->beforeSubmit($table, $id, $saved, $row);
        $changed = array_filter($saved, static fn ($value, $field): bool => !\array_key_exists($field, $fields) || $fields[$field] !== $value, \ARRAY_FILTER_USE_BOTH);

        if ([] !== $changed) {
            // A field a callback added has to be a column, or the UPDATE fails without
            // saying why; the create's transaction takes the record back.
            $this->refuseUnknownFields($table, $changed);
            $this->writeBack($table, $id, $changed);
        }
    }

    /**
     * @param array<string, mixed> $changed
     */
    protected function writeBack(string $table, int $id, array $changed): void
    {
        // Past the model: a virtual field goes into its target column, the column's
        // other values kept (v1.6.0). The model instance takes the fields as they are.
        $set = [] === array_intersect_key($changed, VirtualFields::map($table)) ? $changed : VirtualFields::combine($table, $changed, $this->storedRow($table, $id));

        $this->updateRow($table, $id, $set);

        // Contao 5 throws for a table without a registered model; no model, no instance.
        if (isset($GLOBALS['TL_MODELS'][$table])) {
            Model\Registry::getInstance()->fetch($table, $id)?->mergeRow($changed);
        }
    }

    /**
     * The UPDATE of writeBack(), on its own so a test can answer for the database.
     *
     * @param array<string, mixed> $set
     */
    protected function updateRow(string $table, int $id, array $set): void
    {
        Database::getInstance()->prepare('UPDATE ' . $table . ' %s WHERE id=?')->set($set)->execute($id);
    }

    /**
     * Fields whose save_callbacks run on a path of their own and must not run twice:
     * the password is hashed and its callbacks called by MemberPassword (tl_user takes
     * no password through --set at all), the page alias belongs to PageUrlGuard, which
     * also reports route conflicts.
     *
     * @var array<string, list<string>>
     */
    private const OWN_SAVE_PATHS = [
        'tl_member' => ['password'],
        'tl_user'   => ['password'],
        'tl_page'   => ['alias'],
    ];

    /**
     * Refuse a `--set` field that is not a column of this table.
     *
     * `--set gibtesnicht=1` answered `{"status":"ok","updated":["gibtesnicht"]}`.
     * Nothing was written: `Model::save()` filters `arrModified` against
     * `Database::getFieldNames()` and drops what is not a column. But
     * `ModelWriter::update()` reported back the field names it was *given*, so
     * a typo read as a successful change.
     *
     * 🎯 **That is the failure this project keeps hunting: a silent no-op that
     * reports success.** The same shape as an earlier bulk run (174 IDs,
     * one record changed, "0 failed") and the pipx no-op of v0.4.3. A wrong
     * answer that looks like an answer is worse than an error, because nobody
     * goes looking.
     *
     * Refusing rather than reporting truthfully, because there is precedent for
     * it on the read side: `contao:record:list` validates `--fields`, `--filter`
     * and `--order` against the DCA and refuses anything else. Guessing a column
     * name is safe there precisely because it fails loudly. Writing should not
     * be the looser of the two.
     *
     * ⚠️ **Checked against the real columns, not the DCA.** They are not the
     * same set — a DCA can declare a field without an `sql` key, and an extension
     * can leave a column behind. (This once named `tl_layout.rows` as the
     * example; the column exists in 5.3 and 5.7. What the undo work ran into
     * was `rows` being a reserved word in MySQL 8.) What decides
     * whether a write lands is the column list, so that is what this asks, via
     * the very function `Model::save()` uses to make that decision.
     *
     * A failure to read the column list is not treated as a failed check: if the
     * database cannot answer, the write will fail on its own terms and say so.
     * Blocking here on a lookup error would turn an infrastructure problem into
     * a confusing validation message.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException when a field is not a column of $table
     */
    /**
     * `id` and `tstamp` are never `--set` values, on any table.
     *
     * 🔴 **`--set id=…` really renumbered the row.** Contao's `Model::save()`
     * has explicit handling for it — *"Track primary key changes"*, it keeps the
     * OLD key for the `WHERE` and writes the new one into the `SET`
     * (`Contao\Model::save()`). `ModelWriter::update()` assigns every field to
     * the model, so nothing stood in the way. Measured against the released
     * v1.0.0:
     *
     *     member-group update 12 --set id=9012
     *     -> {"status":"ok","id":12,"updated":["id"]}      … and the row is 9012
     *
     * Three things go wrong at once: the back end cannot do this (`id` is in no
     * palette); the version snapshot is taken under the old id, so the renumbered
     * row loses its history; and the answer reports the id the caller passed in,
     * not the one that now exists.
     *
     * 🎯 **On `tl_user` it is privilege escalation.** Page ownership is
     * `$cuser === $user->id` with a fallback to `Config defaultUser`, which is
     * user 1 almost everywhere: move the admin off id 1 and another account onto
     * it, and that account inherits the rights. Two ordinary update calls, no
     * password involved.
     *
     * `tstamp` is refused for a quieter reason: `ModelWriter::update()` sets it
     * to `time()` after the field loop, so `--set tstamp=0` was reported as
     * written and never was — the silent-success shape this bundle keeps hunting.
     *
     * ⚠️ Compared case-insensitively and trimmed. MySQL column names are not
     * case-sensitive, so `--set ID=9012` addresses the same column, and only the
     * spelling would have differed.
     *
     * Fixed in v1.1.0, but the hole is
     * older: it was open on every table whose update command had no allow list
     * of its own, which was all of them but `tl_member` and `tl_user`.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException when a field addresses the row's identity
     */
    protected function refuseIdentityFields(array $fields): void
    {
        $hit = [];

        foreach (array_keys($fields) as $name) {
            if (\in_array(strtolower(trim((string) $name)), self::IDENTITY_FIELDS, true)) {
                $hit[] = $name;
            }
        }

        if ([] === $hit) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Not settable: %s. Nothing was written. `id` is the row itself — writing it '
            . 'renumbers the record, loses its version history and would let page ownership '
            . 'be moved between accounts; `tstamp` is set by the write itself. Neither can '
            . 'be changed in the back end either.',
            implode(', ', $hit),
        ));
    }

    /**
     * The `--set` keys that hit a deny list, compared the way a column is.
     *
     * ⚠️ **Case-insensitive and trimmed, and that is not cosmetic.** MySQL column
     * names are not case-sensitive, so `--set Password=…` addresses the same
     * column as `password`. A plain `array_intersect` on the raw keys would have
     * let the capitalised spelling past the deny list; it would still have been
     * stopped by the column check below, but only while a database can answer —
     * `refuseUnknownFields()` returns silently when the column list cannot be
     * read. A guard that depends on another guard's availability is not a guard.
     *
     * @param array<string, mixed> $fields
     * @param list<string>         $denied lower case
     *
     * @return list<string> the offending keys as the caller spelled them
     */
    protected function deniedAmong(array $fields, array $denied): array
    {
        $hit = [];

        foreach (array_keys($fields) as $name) {
            if (\in_array(strtolower(trim((string) $name)), $denied, true)) {
                $hit[] = (string) $name;
            }
        }

        return $hit;
    }

    protected function refuseUnknownFields(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        $columns = $this->tableColumns($table);
        if ([] === $columns) {
            return;
        }

        // A virtual field is stored in its target column (v1.6.0).
        $unknown = array_values(array_diff(array_keys($fields), $columns, array_keys(VirtualFields::map($table))));
        if ([] === $unknown) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Not a column of %s: %s. Nothing was written. Contao drops unknown fields on '
            . 'save, so passing one used to report success while changing nothing — check '
            . 'the spelling against `contao:dca:schema %s`.',
            $table,
            implode(', ', $unknown),
            $table,
        ));
    }

    /**
     * The complete field set for a create, options included, rules applied once.
     *
     * 🎯 **Every create command used to take its own options past the rules.**
     * `--set` pairs went through `convertFields()`; `--name`, `--title`,
     * `--email` and the computed values beside them were assigned straight onto
     * the model afterwards. So `theme create --name "Contao Official Demo"`
     * happily made a second theme under a name `eval.unique` forbids —
     * demonstrated half an hour after the `unique` check
     * was added and believed to cover creates.
     *
     * Three commands had noticed and each written their own check
     * (`UserGroupCreate`, `MemberGroupCreate`, `FormCreate`). That is the shape
     * this bundle keeps learning to distrust: a rule every command has to
     * remember, which most of them did not.
     *
     * So a create hands over what it produced itself, and the whole record —
     * options, computed values, `--set` — is judged and converted together.
     *
     * ⚠️ **`--set` still wins on a collision**, which is what the direct
     * assignments did before: they ran first, and the `--set` loop overwrote
     * them. Preserved deliberately; whether `--set name=x` *should* override
     * `--name y` is a separate question with its own answer.
     *
     * @param array<string, mixed> $own the command's own options and computed values
     * @param array<string, mixed> $set the parsed `--set` pairs
     *
     * @return array<string, mixed>
     */
    /**
     * The sorting value for a record created at the end of its siblings.
     *
     * Until v0.13.0 pages, articles, content elements and FAQs were created with
     * `sorting = 0` — only the form field and image size item commands computed a
     * value, each with a private copy. See SortingOnCreateTest.
     *
     * Siblings are the same `pid`, and for a `dynamicPtable` table the same
     * `ptable`. Hand the result to preparedFields() as the command's own value, so
     * a `--set sorting=` of the caller still wins.
     *
     * `$table` is always a literal of the calling command, never caller input.
     */
    protected function nextSorting(string $table, int $pid, ?string $ptable = null): int
    {
        return $this->sortingAfter($this->maxSorting($table, $pid, '' === $ptable ? null : $ptable));
    }

    /**
     * The highest sorting value among the siblings, or null when there are none.
     *
     * Only the lookup — the rule stays in nextSorting(). A command that already has
     * a Doctrine connection overrides this, which keeps it testable with a mock.
     */
    protected function maxSorting(string $table, int $pid, ?string $ptable): ?int
    {
        $sql    = 'SELECT MAX(sorting) AS max_sorting FROM ' . $table . ' WHERE pid=?';
        $params = [$pid];

        if (null !== $ptable) {
            $sql     .= ' AND ptable=?';
            $params[] = $ptable;
        }

        $row = Database::getInstance()->prepare($sql)->execute(...$params)->fetchAssoc();
        $max = \is_array($row) ? ($row['max_sorting'] ?? null) : null;

        return null === $max ? null : (int) $max;
    }

    protected function sortingAfter(?int $max): int
    {
        return Sorting::after($max);
    }

    /**
     * A record that changes its parent goes behind the last of its new siblings.
     *
     * `--set pid=` moved a record but kept its `sorting`, so among the new siblings
     * it landed wherever its old number fell. `DC_Table::cut()` always sets a
     * position; without one, "at the end" is the rule a create follows. A given
     * `sorting` wins, and a write that keeps the parent (and for a `dynamicPtable`
     * table the `ptable`) leaves the position alone. A table without a `sorting`
     * column is not touched. See SortingOnMoveTest (v1.2.0).
     *
     * Call it after convertFields(), with the stored row of the record.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $stored
     *
     * @return array<string, mixed>
     */
    protected function sortingForMove(string $table, array $fields, array $stored): array
    {
        if (\array_key_exists('sorting', $fields) || !\array_key_exists('sorting', $stored) || !\array_key_exists('pid', $stored)) {
            return $fields;
        }

        if (!\array_key_exists('pid', $fields) && !\array_key_exists('ptable', $fields)) {
            return $fields;
        }

        // Today convertFields() has loaded the DCA by here; loaded anyway, so the result
        // does not hang on the order of the calls (v1.11.2, same kind as its fix).
        if (!isset($GLOBALS['TL_DCA'][$table]['config'])) {
            Controller::loadDataContainer($table);
        }

        $dynamic = (bool) ($GLOBALS['TL_DCA'][$table]['config']['dynamicPtable'] ?? false);
        $pid     = (int) ($fields['pid'] ?? $stored['pid']);
        $ptable  = $dynamic ? (string) ($fields['ptable'] ?? $stored['ptable'] ?? '') : '';

        if ($pid === (int) $stored['pid'] && (!$dynamic || $ptable === (string) ($stored['ptable'] ?? ''))) {
            return $fields;
        }

        $fields['sorting'] = $this->nextSorting($table, $pid, $ptable);

        return $fields;
    }

    protected function preparedFields(string $table, array $own, array $set, ?int $excludeId = null): array
    {
        $fields = $this->convertFields($table, array_merge($own, $set), $excludeId);

        // Only on create: an update must not reset what it was not asked to touch.
        return null === $excludeId ? $fields + $this->dcaDefaults($table, $fields) : $fields;
    }

    /**
     * The DCA `default` of every column the new record does not set yet.
     *
     * `DC_Table::create()` does this before its INSERT (5.3, 5.7, 6.0): for each
     * field with a `default` that is a real column, the value — a closure is
     * called, an array serialized. None of the create commands did, and some of
     * those defaults are not cosmetic:
     *
     *  - `tl_module.nl_subscribe`/`nl_unsubscribe`/`reg_text`/`reg_password`, the
     *    mail texts: a subscribe module created here had none, and the first
     *    subscription in the front end ended in a TypeError (HTTP 500);
     *  - `tl_layout.modules`: the back end starts a layout with the article module
     *    in the main column, one created here rendered nothing;
     *  - `tl_page.enableCanonical`, `chmod`, `csp` (`cuser`/`cgroup` the command sets);
     *    `tl_user_group.alpty`/`fop`.
     *
     * Added raw, after the conversions and checks, exactly as the back end inserts
     * them — they are Contao's own values, not the caller's. A closure that cannot
     * run on the console (the `author` defaults read the logged-in back end user)
     * is skipped; the commands set those fields themselves. Language-dependent
     * texts come in the console's language.
     *
     * @param array<string, mixed> $set the fields the record already gets
     *
     * @return array<string, mixed>
     */
    protected function dcaDefaults(string $table, array $set): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $columns  = $this->tableColumns($table);
        $defaults = [];

        foreach ($GLOBALS['TL_DCA'][$table]['fields'] ?? [] as $name => $def) {
            if (!\is_array($def) || !\array_key_exists('default', $def) || \array_key_exists($name, $set)) {
                continue;
            }

            // Where the columns cannot be read, no default is guessed onto one.
            if (!\in_array($name, $columns, true)) {
                continue;
            }

            $default = $def['default'];

            if ($default instanceof \Closure) {
                try {
                    $default = $default(RecordDataContainer::create($table, 0, []));
                } catch (\Throwable) {
                    continue;
                }
            }

            if (null === $default) {
                continue;
            }

            $defaults[$name] = \is_array($default) ? serialize($default) : $default;
        }

        return $defaults;
    }

    /**
     * The alias to store: the one given, or one generated and made unique.
     *
     * Contao splits these two cases and answers them differently
     * (`tl_news::generateAlias` and its twins):
     *
     *  - **given** — a duplicate is an error. The caller chose it, so silently
     *    changing it would store something they did not ask for.
     *  - **generated** — the slug service is handed an `$aliasExists` callback
     *    and appends until it fits. Refusing here would make this bundle
     *    stricter than the back end for a value the caller never typed.
     *
     * Only the numeric refusal is applied to both: Contao cannot tell `123`
     * apart from a record ID, so it is never a legal alias.
     *
     * The duplicate case for a *given* alias is not handled here — it falls to
     * the `unique` check in `convertFields()`, which is where every other
     * uniqueness answer comes from.
     *
     * @throws \InvalidArgumentException on a purely numeric alias
     */
    protected function resolveAlias(string $table, string $given, string $from, string $field = 'alias', array $record = []): string
    {
        if ('' !== $given) {
            $this->refuseNumericAlias($given);

            return $given;
        }

        // Generated: by the field's own Contao callback where there is one, which
        // honours the language and `validAliasCharacters` of the page the record
        // belongs to. Until v0.16.0 every create made `über-uns` where Contao makes
        // `ueber-uns` (ContaoAliasTest). Pages are generated after
        // the write by PageUrlGuard; the callback needs the saved page.
        if ([] !== $record && 'tl_page' !== $table) {
            try {
                $alias = ContaoAlias::generate($table, $record, $field);
            } catch (\Throwable $e) {
                // A callback that cannot run here (a missing parent, a service it
                // needs) leaves the alias to the fallback below rather than failing
                // the create — the fallback is what every create did until v0.16.0.
                // Not silently: a missing import lands here too and looks exactly
                // like success.
                $alias = null;
                $this->aliasWarning = \sprintf("Contao's alias callback for %s failed (%s: %s); the alias was generated without it.", $table, $e::class, $e->getMessage());

                if (isset($this->logger)) {
                    $this->logger->warning('contao-ai-core-bundle alias fallback', ['table' => $table, 'error' => $e->getMessage()]);
                }
            }

            if (null !== $alias && '' !== $alias) {
                return $alias;
            }
        }

        $base = StringUtil::generateAlias($from);
        $this->refuseNumericAlias($base);

        // ⚠️ Only where the DCA actually says unique. `tl_page.alias` and
        // `tl_article.alias` carry no `eval.unique` — a page alias may repeat
        // across roots, and Contao scopes that check by root and domain in its
        // own `save_callback`. Suffixing them here would rename a page for a
        // clash that is not one.
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'][$field]['eval']['unique'])) {
            return $base;
        }

        if ($this->uniqueValueIsFree($table, $field, $base, null)) {
            return $base;
        }

        // Contao's slug service appends until the callback says free; the shape
        // of the suffix is ours, the behaviour is Contao's.
        for ($i = 2; $i < 100; ++$i) {
            $candidate = $base . '-' . $i;

            if ($this->uniqueValueIsFree($table, $field, $candidate, null)) {
                return $candidate;
            }
        }

        return $base . '-' . substr(md5(uniqid('', true)), 0, 8);
    }

    /**
     * @throws \InvalidArgumentException when the alias is a plain number
     */
    private function refuseNumericAlias(string $alias): void
    {
        if (preg_match('/^[1-9]\d*$/', $alias)) {
            throw new \InvalidArgumentException(\sprintf(
                'A purely numeric alias ("%s") is not allowed — Contao cannot tell it apart '
                . 'from a record ID.',
                $alias,
            ));
        }
    }

    /**
     * Refuse a value that `eval.unique` says is already taken.
     *
     * `tl_user.username`, `tl_member.email`, `tl_theme.name`, the four aliases —
     * thirteen fields across the bundled DCAs carry `eval.unique`, and for most
     * of them there is **no unique index behind it**. The rule lives in the DCA
     * alone, so a write path that goes around `DC_Table` drops it with the rest.
     * Two back end users called the same name is exactly the kind of thing
     * nobody notices until the day it matters which one someone logged in as.
     *
     * 🎯 **Contao's own check, not a rebuilt one.**
     * `Database::isUniqueValue($table, $field, $value, $id)` is public and takes
     * the id to exclude — `DC_Table::save()` calls it with the record being
     * edited, which is what makes "save without changing the name" work. That
     * parameter is the whole reason this was create-only until now: without it,
     * every update of a unique field would refuse itself.
     *
     * ⚠️ **The note that held this back was wrong, and measuring settled it.**
     * It said a DCA-wide check "would also reject renames that pass today
     * (`tl_page.alias`)". `tl_page.alias` has **no** `eval.unique` — page
     * aliases may repeat across roots and are checked by a `save_callback`
     * instead. It was never in scope, so the objection had nothing behind it.
     *
     * An empty value is skipped, the same way `DC_Table::save()` skips it: the
     * check runs only for `(string) $varValue !== ''`. Several unique fields are
     * optional, and refusing the second empty alias would be absurd.
     *
     * @param array<string, mixed> $fields
     * @param int|null             $excludeId the record being updated, or null when creating
     *
     * @throws \InvalidArgumentException listing every value that is already taken
     */
    protected function refuseTakenUniqueValues(string $table, array $fields, ?int $excludeId = null): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $taken = [];

        foreach ($fields as $name => $value) {
            if (empty($GLOBALS['TL_DCA'][$table]['fields'][$name]['eval']['unique'])) {
                continue;
            }
            if (!\is_scalar($value) || '' === (string) $value) {
                continue;
            }

            // Records saved in the back end hold the encoded form (Contao 5), records
            // written here before v1.19.0 the raw one: free only if neither is taken.
            $stored = $this->inputEncoding()->encodeValueOf($table, (string) $name, $value);

            if (!$this->uniqueValueIsFree($table, (string) $name, $value, $excludeId)
                || ($stored !== $value && \is_scalar($stored) && !$this->uniqueValueIsFree($table, (string) $name, $stored, $excludeId))) {
                $taken[] = \sprintf('%s=%s', $name, (string) $value);
            }
        }

        if ([] === $taken) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Already taken in %s: %s. Nothing was written. The DCA marks these fields '
            . 'unique, and the back end refuses a duplicate the same way.',
            $table,
            implode('; ', $taken),
        ));
    }

    /**
     * Whether $value is still free in $table.$field, ignoring record $excludeId.
     *
     * `Database::isUniqueValue()` is the function `DC_Table::save()` calls, so
     * asking it is asking the thing that decides the answer in the back end
     * rather than a second implementation that could drift from it.
     *
     * Its own method so a test can answer for it, and so a database that cannot
     * be reached says "free" rather than "taken": no answer is not the same as
     * a duplicate, and the write then fails on its own terms — same reasoning
     * as `tableColumns()`.
     */
    protected function uniqueValueIsFree(string $table, string $field, mixed $value, ?int $excludeId): bool
    {
        try {
            return (bool) \Contao\Database::getInstance()->isUniqueValue($table, $field, $value, $excludeId);
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * DCA `rgxp` names and the `Validator` method Contao checks them with.
     *
     * Lifted from the switch in `Widget::validator()`, one line per case, in
     * the same order. Not invented here: `rgxp` is a keyword, not a regular
     * expression, and Contao resolves each keyword to exactly one of these.
     *
     * ⚠️ **`date`, `time` and `datim` are deliberately absent.** Their `rgxp`
     * describes the *widget input* — a date in the configured display format —
     * and `DC_Table::save()` converts that to a timestamp before it reaches the
     * column. `--set` writes the stored form, so `--set date=1756598400` is
     * correct and `Validator::isDatim('1756598400')` would refuse it. Checking
     * them here would reject the right value and accept the wrong one.
     *
     * `friendly` and `emails` are handled separately below; both need the value
     * split before an address check.
     */
    private const RGXP_VALIDATORS = [
        'digit'       => 'isNumeric',
        'natural'     => 'isNatural',
        'alpha'       => 'isAlphabetic',
        'alnum'       => 'isAlphanumeric',
        'extnd'       => 'isExtendedAlphanumeric',
        'email'       => 'isEmail',
        'url'         => 'isUrl',
        'alias'       => 'isAlias',
        'folderalias' => 'isFolderAlias',
        'phone'       => 'isPhone',
        'prcnt'       => 'isPercent',
        'locale'      => 'isLocale',
        'language'    => 'isLanguage',
        'fieldname'   => 'isFieldName',
    ];

    /**
     * Refuse a `--set` value that Contao's own widget would refuse.
     *
     * `eval.rgxp` is the rule behind "that is not an e-mail address" in the back
     * end. `DC_Table` enforces it by running every field through its widget;
     * this write path goes around `DC_Table`, so until now `--set sender=keine`
     * landed in the column unchallenged. 145 `rgxp` declarations across 28 DCA
     * files in a stock Contao 5.7.12 — the largest DCA rule this bundle was
     * still ignoring.
     *
     * 🎯 **Same shape as `unique` and the empty-value mapping: a rule that lives
     * in the DCA and is lost together with `DC_Table` when you write past it.**
     * And the same answer — ask Contao. Every keyword resolves to one
     * `Validator` method, so this is Contao's rule executed, not a second
     * opinion about what an e-mail address is.
     *
     * Three things are skipped rather than refused, each for a reason:
     *
     *  - **an empty value** — `Widget::validator()` returns before the switch
     *    when the input is `''`, so an empty optional field is not a format
     *    error. Composes with `convertEmptyValues()`, which maps it afterwards.
     *  - **a non-scalar value** — arrays reach the widget as arrays and take a
     *    different path there; nothing in `--set` produces one.
     *  - **an unknown `rgxp`** — extensions add their own through the
     *    `addCustomRegexp` hook. Refusing what this list does not know would
     *    break a field whose rule simply lives elsewhere.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException listing every value that fails its rule
     */
    protected function refuseInvalidValues(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $offenders = [];

        foreach ($fields as $name => $value) {
            $def  = $GLOBALS['TL_DCA'][$table]['fields'][$name] ?? [];
            $rgxp = $def['eval']['rgxp'] ?? null;

            if (!\is_string($rgxp) || '' === $rgxp || !\is_scalar($value)) {
                continue;
            }

            // The widget decides which parts the rgxp applies to — never a
            // serialized whole or a comma list. See RgxpPartsTest.
            foreach ($this->rgxpParts($def, (string) $value) as $part) {
                if ('' !== $part && !$this->passesRgxp($rgxp, $part)) {
                    $offenders[] = \sprintf('%s=%s (expected: %s)', $name, $part, $rgxp);
                }
            }
        }

        if ([] === $offenders) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Rejected by the DCA rule for %s: %s. Nothing was written. These are Contao\'s '
            . 'own eval.rgxp rules — the same ones the back end applies to the field.',
            $table,
            implode('; ', $offenders),
        ));
    }

    /**
     * Refuse what `Widget::validator()` refuses besides `rgxp`: `maxlength`,
     * `minlength`, `minval`, `maxval` and `nospace`.
     *
     * Before v0.26.0, `member create --username "anna muster"`
     * was stored, where the back end says "no spaces allowed"; a username over 64
     * characters ended in a database error on a strict server and was cut off
     * silently on a lax one. The rules are the widget's, checked the widget's way:
     *
     *  - on the **trimmed** value, and not at all when it is empty — the widget
     *    trims before it checks and returns early on `''`
     *  - `maxlength`/`minlength` in characters (`mb_strlen`), `minval`/`maxval`
     *    only on numeric input, and each only when the rule is set to something
     *    truthy — a `minval` of `0` is no rule in Contao either
     *  - on the same parts as `rgxp` (the value half of an inputUnit, the entries
     *    of a multi-value text field); a serialized list is checked entry by
     *    entry, as the widget runs itself over an array
     *  - never on a `password` field: what arrives here is already a hash, the
     *    plain password is checked where it is read (MemberPassword)
     *
     * Measured against the raw value, which is never longer than what the back
     * end measures (it counts after entity encoding), so this refuses nothing the
     * back end would accept.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException listing every value that breaks a limit
     */
    protected function refuseWidgetLimitViolations(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $offenders = [];

        foreach ($fields as $name => $value) {
            $def  = $GLOBALS['TL_DCA'][$table]['fields'][$name] ?? [];
            $eval = \is_array($def['eval'] ?? null) ? $def['eval'] : [];

            if (!\is_scalar($value) || 'password' === ($def['inputType'] ?? null)) {
                continue;
            }

            $maxlength = (int) ($eval['maxlength'] ?? $this->sqlLengthLimit($def));
            $minlength = (int) ($eval['minlength'] ?? 0);
            $minval    = $eval['minval'] ?? null;
            $maxval    = $eval['maxval'] ?? null;
            $nospace   = (bool) ($eval['nospace'] ?? false);

            if (0 === $maxlength && 0 === $minlength && !$minval && !$maxval && !$nospace) {
                continue;
            }

            foreach ($this->limitParts($def, (string) $value) as $part) {
                $part = trim($part);

                if ('' === $part) {
                    continue;
                }

                $length = mb_strlen($part);

                // `$varInput &&` in the widget: "0" is never a length error there.
                if ('0' === $part) {
                    $length = null;
                }

                if (null !== $length && $maxlength > 0 && $length > $maxlength) {
                    $offenders[] = \sprintf('%s has %d characters (maxlength %d)', $name, $length, $maxlength);
                }

                if (null !== $length && $minlength > 0 && $length < $minlength) {
                    $offenders[] = \sprintf('%s has %d characters (minlength %d)', $name, $length, $minlength);
                }

                if ($minval && is_numeric($part) && $part < $minval) {
                    $offenders[] = \sprintf('%s=%s (minval %s)', $name, $part, $minval);
                }

                if ($maxval && is_numeric($part) && $part > $maxval) {
                    $offenders[] = \sprintf('%s=%s (maxval %s)', $name, $part, $maxval);
                }

                if ($nospace && preg_match('/[\t ]+/', $part)) {
                    $offenders[] = \sprintf('%s="%s" (no spaces allowed)', $name, $part);
                }
            }
        }

        if ([] === $offenders) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Rejected by the DCA rule for %s: %s. Nothing was written. These are the limits '
            . 'the back end\'s widget applies to the field (eval.maxlength, minlength, minval, '
            . 'maxval, nospace).',
            $table,
            implode('; ', $offenders),
        ));
    }

    /**
     * Refuse a value that only the encoding pushes over `maxlength`.
     *
     * On Contao 5, `Widget::validator()` measures the submitted value, which is
     * already encoded: `(` counts as five characters. refuseWidgetLimitViolations()
     * measures the raw value; this measures what will be stored, as the back end
     * does — and a `varchar(255)` would otherwise cut the text off or refuse it on
     * a strict server. The value half of an inputUnit counts; lists are left to the
     * widget check, as there.
     *
     * @param array<string, mixed> $before the values before InputEncoding
     * @param array<string, mixed> $after  the values as they will be stored
     *
     * @throws \InvalidArgumentException listing every value that is too long once encoded
     */
    protected function refuseEncodedLengthViolations(string $table, array $before, array $after): void
    {
        $dca       = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];
        $offenders = [];

        foreach ($after as $field => $value) {
            if (!\is_string($value) || ($before[$field] ?? null) === $value || !\is_array($dca[$field] ?? null)) {
                continue;
            }

            $def   = $dca[$field];
            $limit = (int) ($def['eval']['maxlength'] ?? 0) ?: $this->sqlLengthLimit($def);

            if ($limit <= 0) {
                continue;
            }

            if ('inputUnit' === ($def['inputType'] ?? null)) {
                $pair  = @unserialize($value, ['allowed_classes' => false]);
                $value = \is_array($pair) ? (string) ($pair['value'] ?? '') : '';
            } elseif (StructuredFields::storesArray($def) || !empty($def['eval']['multiple'])) {
                continue;
            }

            $length = mb_strlen(trim($value));

            if ($length > $limit) {
                $offenders[] = \sprintf('%s has %d characters once encoded, %d allowed', $field, $length, $limit);
            }
        }

        if ([] === $offenders) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Too long for %s: %s. Nothing was written. Contao stores the characters # < > ( ) \\ = " \' '
            . 'as entities (e.g. "(" as "&#40;", five characters), and the back end measures the '
            . 'stored form the same way. Shorten the text or use fewer of these characters.',
            $table,
            implode('; ', $offenders),
        ));
    }

    /**
     * Refuse a `pid` that points at no record of the parent table.
     *
     * Before this check, `content create
     * --pid 99999` stored an element below an article that does not exist, and
     * `article`, `news` and `faq create` did the same. The back end cannot get
     * there — `DC_Table` creates a child from its parent's list — so this is
     * another rule lost by writing around it. Such a record is invisible
     * everywhere: no parent lists it, no delete cascade reaches it.
     *
     * The parent table comes from the DCA, the way Contao reads it:
     *
     * | DCA | parent |
     * |---|---|
     * | `config.dynamicPtable` | the record's `ptable` (given, stored, or `config.ptable`) |
     * | `config.ptable` | that table |
     * | tree without `ptable` (`list.sorting.mode` 5, `tl_page`) | the table itself; `0` is the top level |
     * | anything else | not checked — nothing to check against |
     *
     * Runs when `pid` or `ptable` is written, on create and on update (`--set
     * pid=…` moves a record). On an update the stored value fills in the half
     * that is not given. An empty `pid` counts as `0`, which is what gets stored.
     * In a tree, a record cannot be moved below itself or its own subrecords.
     * A `ptable` naming a table that does not exist is refused as such.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException naming the table and ID that were not found
     */
    protected function refuseMissingParent(string $table, array $fields, ?int $excludeId = null): void
    {
        $hasPid    = \array_key_exists('pid', $fields);
        $hasPtable = \array_key_exists('ptable', $fields);

        if (!$hasPid && !$hasPtable) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['config'])) {
            Controller::loadDataContainer($table);
        }

        // The stored row only for the half that is not given (until v0.27.0
        // one SELECT per record on a bulk move was spent for nothing).
        $dynamic = (bool) ($GLOBALS['TL_DCA'][$table]['config']['dynamicPtable'] ?? false);
        $stored  = null !== $excludeId && (!$hasPid || ($dynamic && !$hasPtable))
            ? $this->storedRow($table, $excludeId)
            : [];

        $pid = $hasPid ? $fields['pid'] : ($stored['pid'] ?? null);

        // `--set pid=` is stored as 0 by convertEmptyValues() further down.
        if ($hasPid && (null === $pid || '' === $pid)) {
            $pid = 0;
        }

        if (!is_numeric($pid)) {
            return;
        }

        $parent = $this->parentTable($table, (string) ($fields['ptable'] ?? $stored['ptable'] ?? ''));

        if (null === $parent) {
            return;
        }

        if (!$this->tableExists($parent)) {
            throw new \InvalidArgumentException(\sprintf(
                'There is no table %s on this installation, so it cannot be the parent (ptable) of '
                . 'a %s record. Nothing was written.',
                $parent,
                $table,
            ));
        }

        $pid = (int) $pid;

        if ($parent === $table) {
            if (0 === $pid) {
                return;
            }

            // A tree record below itself or its own descendant detaches the branch
            // from the tree. The back end's drag and drop does not offer it.
            if (null !== $excludeId && $this->isSelfOrDescendant($table, $pid, $excludeId)) {
                throw new \InvalidArgumentException(\sprintf(
                    'A %s record cannot be moved below itself or one of its own subrecords '
                    . '(%d is %d or below it). Nothing was written.',
                    $table,
                    $pid,
                    $excludeId,
                ));
            }
        }

        if ($this->recordExists($parent, $pid)) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'No %s record with ID %d to be the parent of this %s record. Nothing was written. '
            . 'Read the parent ID back before using it.',
            $parent,
            $pid,
            $table,
        ));
    }

    /**
     * Whether $candidate is $id itself or lies somewhere below it in the tree.
     */
    private function isSelfOrDescendant(string $table, int $candidate, int $id): bool
    {
        // Bounded: a tree that already contains a loop must not hang the command.
        for ($step = 0, $current = $candidate; $step < 1000 && $current > 0; ++$step) {
            if ($current === $id) {
                return true;
            }

            $current = $this->parentIdOf($table, $current) ?? 0;
        }

        return false;
    }

    /**
     * The `pid` stored for a row, or null when the row does not exist.
     */
    protected function parentIdOf(string $table, int $id): ?int
    {
        $row = $this->storedRow($table, $id);

        return isset($row['pid']) && is_numeric($row['pid']) ? (int) $row['pid'] : null;
    }

    /**
     * Whether the table exists. Its own method so tests can answer it.
     */
    protected function tableExists(string $table): bool
    {
        return (bool) preg_match('/^[a-z0-9_]+$/i', $table) && Database::getInstance()->tableExists($table);
    }

    /**
     * The table a record's `pid` points into, or null when the DCA does not say.
     */
    protected function parentTable(string $table, string $ptable = ''): ?string
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['config'])) {
            Controller::loadDataContainer($table);
        }

        $config = $GLOBALS['TL_DCA'][$table]['config'] ?? [];

        if (($config['dynamicPtable'] ?? false) && '' !== $ptable) {
            return $ptable;
        }

        if (\is_string($config['ptable'] ?? null) && '' !== $config['ptable']) {
            return $config['ptable'];
        }

        if (5 === (int) ($GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'] ?? 0)) {
            return $table;
        }

        return null;
    }

    /**
     * Whether a row with this ID exists. Its own method so tests can answer it.
     */
    protected function recordExists(string $table, int $id): bool
    {
        if (!preg_match('/^[a-z0-9_]+$/i', $table)) {
            return false;
        }

        return Database::getInstance()->prepare('SELECT id FROM ' . $table . ' WHERE id=?')->limit(1)->execute($id)->numRows > 0;
    }

    /**
     * The `maxlength` Contao's widget takes from the column when `eval` has none.
     *
     * `Widget::getAttributesFromDca()` uses `sql.length` when the field declares
     * no `eval.maxlength` (and `sql` is an array without `columnDefinition`).
     * Only for `text` and `textarea`: other widgets validate differently, and a
     * fileTree arrives as a 36-character UUID for a 16-byte binary column.
     *
     * @param array<string, mixed> $def
     */
    private function sqlLengthLimit(array $def): int
    {
        $sql = $def['sql'] ?? null;

        if (!\is_array($sql) || isset($sql['columnDefinition'])
            || !\in_array($def['inputType'] ?? null, ['text', 'textarea'], true)
            || \in_array($sql['type'] ?? null, ['binary', 'blob'], true)) {
            return 0;
        }

        return (int) ($sql['length'] ?? 0);
    }

    /**
     * The parts the widget limits apply to: the `rgxp` parts, except that a
     * serialized list is taken apart instead of being measured as one string.
     *
     * @param array<string, mixed> $def
     *
     * @return list<string>
     */
    private function limitParts(array $def, string $value): array
    {
        $parts = $this->rgxpParts($def, $value);

        if ([$value] !== $parts) {
            return $parts;
        }

        $unserialized = @unserialize($value, ['allowed_classes' => false]);

        if (!\is_array($unserialized)) {
            // The comma form of a list field is split later by
            // convertMultipleFields(); measured here the same way (v0.27.0).
            $storesArray = ($def['eval']['multiple'] ?? false)
                || \in_array($def['inputType'] ?? null, self::ARRAY_INPUT_TYPES, true);

            return $storesArray ? array_map('trim', explode(',', $value)) : $parts;
        }

        $leaves = [];
        array_walk_recursive($unserialized, static function ($leaf) use (&$leaves): void {
            $leaves[] = self::scalarPart($leaf);
        });

        return $leaves;
    }

    private ?OptionsResolver $optionsResolver = null;

    #[Required]
    public function setOptionsResolver(OptionsResolver $optionsResolver): void
    {
        $this->optionsResolver = $optionsResolver;
    }

    /**
     * Refuse a value of a palette selector that Contao does not offer (v1.6.1).
     *
     * 🔴 **Measured:** `content create --type texxt` stored a visible
     * element of a type that does not exist, `page update --set type=foo` a page type
     * nobody registered. refuseInvalidOptions() checks declared `options` only, and
     * the selectors of pages and content elements take theirs from a callback — the
     * general decision against `options_callback` predates OptionsResolver.
     * A selector decides the whole palette, so a wrong one leaves a record nothing can
     * render; this is the narrow case. All callback options are a separate question
     * (they may answer per record and per user).
     *
     * Cannot the options be resolved, nothing is refused — the list is not guessed.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException naming the values Contao offers
     */
    protected function refuseUnknownSelectorValues(string $table, array $fields, ?int $id): void
    {
        if (null === $this->optionsResolver) {
            return;
        }

        $selectors = $GLOBALS['TL_DCA'][$table]['palettes']['__selector__'] ?? [];

        if (!\is_array($selectors)) {
            return;
        }

        $record = null;

        foreach ($fields as $name => $value) {
            $def = $GLOBALS['TL_DCA'][$table]['fields'][$name] ?? null;

            // Only selectors whose list is not in the DCA itself: a declared `options`
            // list is checked by refuseInvalidOptions(), a checkbox selector is a flag.
            if (!\in_array($name, $selectors, true) || !\is_array($def) || isset($def['options'])
                || !\in_array($def['inputType'] ?? null, ['select', 'radio'], true) || !\is_scalar($value)
                // A list of values is no palette choice; a blank where the field offers one is "cleared".
                || !empty($def['eval']['multiple']) || ('' === (string) $value && !empty($def['eval']['includeBlankOption']))) {
                continue;
            }

            $record ??= $this->storedRow($table, $id);

            // The value it already has: the back end keeps the current option although a
            // user may not choose it (PageTypeOptionsListener), and a whole record written
            // back in the chat would otherwise be refused for a field it did not change.
            if (\array_key_exists($name, $record) && (string) $record[$name] === (string) $value) {
                continue;
            }

            $allowed =$this->optionsResolver->values($table, (string) $name, array_merge($record, $fields), (int) ($record['id'] ?? 0));

            // Cannot say — not guessed, as for customTpl.
            if (null === $allowed || [] === $allowed || \in_array((string) $value, $allowed, true)) {
                continue;
            }

            throw new \InvalidArgumentException(\sprintf(
                'Not a value Contao offers for %s.%s: %s. Nothing was written. Available: %s. '
                . 'Look the list up with `contao:dca:options %s %s`, the fields of a %s with `contao:dca:palette %s --set %s=<value>`.',
                $table,
                $name,
                (string) $value,
                implode(', ', array_values(array_filter($allowed, static fn (string $v): bool => '' !== $v))),
                $table,
                $name,
                $name,
                $table,
                $name,
            ));
        }
    }

    /**
     * Refuse a `customTpl` that is not among the templates Contao offers for the record.
     *
     * 🟡 **Measured:** `--set customTpl=content_element/text/
     * gibtesnicht` was stored with `ok`; the element then silently renders its default.
     *
     * `options_callback` fields are not enforced in general (see refuseInvalidOptions()).
     * `customTpl` is the exception because Contao's `TemplateOptionsListener` needs only
     * the element type, which the record carries. An empty value clears the template.
     * When the options cannot be resolved, nothing is refused — the list is not guessed.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $record the stored row on an update, empty on a create
     *
     * @throws \InvalidArgumentException naming the valid templates
     */
    protected function refuseUnknownTemplates(string $table, array $fields, array $record): void
    {
        $value = $fields['customTpl'] ?? '';

        if (null === $this->optionsResolver || !\is_string($value) || '' === $value) {
            return;
        }

        $allowed = $this->optionsResolver->values($table, 'customTpl', array_merge($record, $fields), (int) ($record['id'] ?? 0));

        if (null === $allowed || \in_array($value, $allowed, true)) {
            return;
        }

        $variants = array_values(array_filter($allowed, static fn (string $t): bool => '' !== $t));

        throw new \InvalidArgumentException(\sprintf(
            'Not a template Contao offers for this record: customTpl=%s. Nothing was written. Available: %s',
            $value,
            // '' is Contao's default template — say so instead of "none".
            [] === $variants ? 'only the default template (customTpl=)' : implode(', ', $variants) . ', or the default (customTpl=)',
        ));
    }

    /**
     * The stored row of a record being updated, or an empty array for a create.
     *
     * @return array<string, mixed>
     */
    protected function storedRow(string $table, ?int $id): array
    {
        if (null === $id) {
            return [];
        }

        $row = Database::getInstance()->prepare('SELECT * FROM ' . $table . ' WHERE id=?')->execute($id)->fetchAssoc();

        return \is_array($row) ? $row : [];
    }

    /**
     * The parts of a value that `eval.rgxp` applies to, as Contao's widget sees them.
     *
     * | widget | parts |
     * |---|---|
     * | `inputUnit` | the value (the unit goes against options) |
     * | `imageSize` | width `[0]` and height `[1]` (`[2]` is a size ID or mode) |
     * | `timePeriod` | the value (the unit goes against options) |
     * | `text` with `eval.multiple` | every entry, comma list or serialized |
     * | anything else | the value as a whole |
     *
     * Until v0.13.0 only `inputUnit` was split; an image size and the multi-entry
     * text fields could not be written in any form. See RgxpPartsTest.
     *
     * @param array<string, mixed> $def
     *
     * @return list<string>
     */
    private function rgxpParts(array $def, string $value): array
    {
        $type = $def['inputType'] ?? null;

        if ('inputUnit' === $type) {
            return [$this->inputUnitHalves($def, $value)['value'] ?? $value];
        }

        $unserialized = @unserialize($value, ['allowed_classes' => false]);
        $isArray      = \is_array($unserialized);

        if ('imageSize' === $type) {
            return $isArray
                ? [self::scalarPart($unserialized[0] ?? ''), self::scalarPart($unserialized[1] ?? '')]
                : [$value];
        }

        if ('timePeriod' === $type) {
            return $isArray ? [self::scalarPart($unserialized['value'] ?? '')] : [$value];
        }

        if ('text' === $type && ($def['eval']['multiple'] ?? false)) {
            $entries = $isArray ? array_values($unserialized) : explode(',', $value);

            return array_map(static fn ($entry): string => trim(self::scalarPart($entry)), $entries);
        }

        return [$value];
    }

    private static function scalarPart(mixed $part): string
    {
        return \is_scalar($part) ? (string) $part : '';
    }

    /**
     * The two halves of an `inputUnit` value, or null for any other field.
     *
     * By the time the checks run, `convertInputUnitFields()` has already turned
     * the input into `serialize(['value' => …, 'unit' => …])`. A value that is
     * not (yet) serialized is the value half on its own, with no unit to check.
     *
     * @param array<string, mixed> $def
     *
     * @return array{value: string, unit: string}|null
     */
    private function inputUnitHalves(array $def, mixed $value): ?array
    {
        if ('inputUnit' !== ($def['inputType'] ?? null) || !\is_scalar($value)) {
            return null;
        }

        $pair = @unserialize((string) $value, ['allowed_classes' => false]);

        if (\is_array($pair) && \array_key_exists('value', $pair)) {
            return [
                'value' => \is_scalar($pair['value']) ? (string) $pair['value'] : '',
                'unit'  => \is_scalar($pair['unit'] ?? null) ? (string) $pair['unit'] : '',
            ];
        }

        return ['value' => (string) $value, 'unit' => ''];
    }

    /**
     * Whether one value satisfies one `rgxp` keyword.
     *
     * Unknown keywords pass: see the note on custom regexps above.
     */
    private function passesRgxp(string $rgxp, string $value): bool
    {
        // Contao decodes entities before these two, so the same input has to be
        // judged the same way here.
        if ('extnd' === $rgxp || 'phone' === $rgxp) {
            $value = html_entity_decode($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5);
        }

        // "Name <addr>" — Contao splits it and checks the address half.
        if ('friendly' === $rgxp) {
            [, $address] = StringUtil::splitFriendlyEmail($value);

            return Validator::isEmail($address);
        }

        // A comma-separated list; every entry has to hold up.
        if ('emails' === $rgxp) {
            foreach (StringUtil::trimsplit(',', $value) as $address) {
                if ('' !== $address && !Validator::isEmail($address)) {
                    return false;
                }
            }

            return true;
        }

        $method = self::RGXP_VALIDATORS[$rgxp] ?? null;

        return null === $method || Validator::$method($value);
    }

    /**
     * The strings a boolean column accepts. Everything else is refused.
     *
     * Not a taste decision — this is the set Contao itself produces for such a
     * column: `''` is what an unchecked checkbox submits, `'1'` what a checked
     * one and the back end's toggle write, and `'0'` what this class's own
     * `booleanFlag()` emits.
     *
     * ⚠️ **`'true'` and `'yes'` are deliberately absent.** Accepting them would
     * be inventing a vocabulary Contao does not have, and every caller would
     * then have to guess which words this bundle happens to know.
     *
     * They were never a working input either. Measured:
     * `--set published=true` exits 1 with a `DriverException` on Contao 5.7.13
     * and leaves the record untouched. Accepting it here would not restore old
     * behaviour — it would add new behaviour, on the one field where being
     * wrong publishes something.
     */
    private const BOOLEAN_INPUTS = ['', '0', '1'];

    /**
     * Refuse a value that is not in the field's declared option list.
     *
     * 🔴 **The gap, measured.** `--set consho_shop=999` wrote a
     * number with no record behind it and answered `{"status":"ok"}`. The back
     * end prevents that with a select list; the database does not, and this
     * write path goes around the widget. Same shape as `unique`, `eval.rgxp`
     * and the empty-value mapping — a rule that lives in the DCA and is lost
     * together with `DC_Table`.
     *
     * ## Only `options`. Not `foreignKey`, not `options_callback`.
     *
     * Of 1183 fields in a stock 5.7.13 with all five optional bundles, 279
     * declare an options source. The split decided the scope:
     *
     * | source | fields | enforced | why |
     * |---|---|---|---|
     * | `options` | 94 | **yes** | the list is in the DCA, complete and closed |
     * | `foreignKey` | 79 | no | see below |
     * | `options_callback` | 106 | no | needs a live `DataContainer` this path has not, and may answer differently per record |
     *
     * ⚠️ **`foreignKey` is deliberately not enforced, and the measurement is
     * why.** Of 55 scalar, checkable foreign-key fields on that installation,
     * one was broken: `tl_news.jumpTo` points at page 13 in all 27 rows that
     * set it, and page 13 does not exist. The field is declared `mandatory`.
     * Contao allowed the page to be deleted and cleans up nothing — so a
     * dangling reference is a state **Contao itself produces**. Refusing it on
     * write while the framework creates it on delete would make this CLI
     * stricter than Contao at a place where Contao has decided otherwise.
     *
     * `DcaSchemaCommand` reports `optionsTarget` (v0.8.1) so a caller who wants
     * the check can do it. That is the honest division: we enforce what the DCA
     * settles, and hand over what it merely describes.
     *
     * The same reasoning as unknown `rgxp` keywords, which pass rather than
     * fail: what an extension contributes is not ours to reject.
     *
     * ## Multi-value fields
     *
     * A field with `eval.multiple` arrives as `"a,b,c"` and is serialized by
     * `convertMultipleFields()` further down, so every part is checked
     * separately here — this is the last point at which they are still readable
     * as the caller typed them. A value that already arrives serialized is
     * checked member by member, the same way that converter recognises it.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException listing every value that is not an option
     */
    protected function refuseInvalidOptions(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $dca       = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];
        $offenders = [];

        foreach ($fields as $name => $value) {
            $def     = $dca[$name] ?? null;
            $allowed = null === $def ? null : $this->optionValues($def);

            // No declared list — nothing to hold the value against.
            if (null === $allowed || [] === $allowed) {
                continue;
            }

            // An inputUnit field: the options list the units, so only the unit
            // half is held against them. The value half is free text or a
            // number and belongs to the rgxp check. See InputUnitValidationTest.
            if ('inputUnit' === ($def['inputType'] ?? null)) {
                $unit = $this->inputUnitHalves($def, $value)['unit'] ?? '';

                if ('' !== $unit && !\in_array($unit, $allowed, true)) {
                    $offenders[] = \sprintf('%s unit=%s (allowed: %s)', $name, $unit, implode(', ', \array_slice($allowed, 0, 12)));
                }

                continue;
            }

            // A timePeriod field (`repeatEach` of an event): the same split — the
            // options list the units, the value half is a number for `rgxp`. Until
            // v0.28.0 the whole serialized pair was held against the units, so no
            // recurring event could be created (Contao 5.3.51). A
            // value that is not a pair is left to refuseUnstructuredValues().
            if ('timePeriod' === ($def['inputType'] ?? null)) {
                $pair = \is_string($value) ? @unserialize($value, ['allowed_classes' => false]) : $value;
                $unit = \is_array($pair) && \is_scalar($pair['unit'] ?? null) ? (string) $pair['unit'] : '';

                if ('' !== $unit && !\in_array($unit, $allowed, true)) {
                    $offenders[] = \sprintf('%s unit=%s (allowed: %s)', $name, $unit, implode(', ', \array_slice($allowed, 0, 12)));
                }

                continue;
            }

            foreach ($this->optionParts($def, $value) as $part) {
                // An empty value is cleared, not chosen; `convertEmptyValues()`
                // maps it afterwards, exactly as `DC_Table::save()` does.
                if ('' === $part || \in_array($part, $allowed, true)) {
                    continue;
                }

                $offenders[] = \sprintf(
                    '%s=%s (allowed: %s)',
                    $name,
                    $part,
                    implode(', ', \array_slice($allowed, 0, 12)) . (\count($allowed) > 12 ? ', …' : ''),
                );
            }
        }

        if ([] === $offenders) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Not an allowed value for %s: %s. Nothing was written. These are the '
            . 'options the DCA declares for the field — the same list the back '
            . 'end offers in its select.',
            $table,
            implode('; ', $offenders),
        ));
    }

    /**
     * The individual values behind one `--set`, as strings.
     *
     * One for a plain field; several for a multi-value one, which arrives
     * comma-separated or already serialized.
     *
     * @param array<string, mixed> $def
     *
     * @return list<string>
     */
    private function optionParts(array $def, mixed $value): array
    {
        if (\is_bool($value) || null === $value) {
            return [];
        }

        if (\is_array($value)) {
            return array_map(static fn ($v): string => (string) $v, array_values($value));
        }

        if (!\is_scalar($value)) {
            return [];
        }

        $value = (string) $value;

        $storesArray = ($def['eval']['multiple'] ?? false)
            || \in_array($def['inputType'] ?? null, self::ARRAY_INPUT_TYPES, true);

        if (!$storesArray) {
            return [$value];
        }

        $unserialized = @unserialize($value, ['allowed_classes' => false]);
        if (\is_array($unserialized)) {
            return array_map(static fn ($v): string => (string) $v, array_values($unserialized));
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $part): bool => '' !== $part,
        ));
    }

    /**
     * Refuse a non-boolean value for a boolean column.
     *
     * 🔴 **Measured against 5.7.13 and 6.0.0**, same command, same
     * input:
     *
     * | `--set` | Contao 5.7.13 | Contao 6.0.0 |
     * |---|---|---|
     * | `sorting=keinezahl` | exit 1, `DriverException` | exit 1, `InvalidArgumentException` naming the field |
     * | `published=vielleicht` | exit 1, `DriverException` | **exit 0, `published=true`** |
     * | `published=true` | exit 1, `DriverException` | **exit 0, `published=true`** |
     * | `published=1` / `=0` / `=` | exit 0, correct | exit 0, correct |
     *
     * Contao 6 casts a value into the column's declared type instead of letting
     * the database refuse it. For integers that is an improvement: the error
     * arrives earlier and names the field. For booleans there is no error left
     * — `(bool) 'vielleicht'` is `true`, so a typo publishes the page.
     *
     * ⚠️ **This is not a defect in Contao.** In the back end the value comes
     * from a checkbox widget, which cannot produce `vielleicht`; the cast never
     * sees anything but `''` or `'1'`. The write path here goes around
     * `DC_Table` and therefore around the widget — the same shape as `unique`,
     * `eval.rgxp` and the empty-value mapping, and it gets the same answer:
     * enforce what the DCA says instead of writing past it.
     *
     * 🎯 **Refused rather than coerced.** Accepting `yes`/`on`/`ja` would invent
     * a rule Contao does not have, and every caller would then have to guess
     * which words this bundle happens to know. A refusal that names the
     * accepted values is something an agent can act on; a coercion is something
     * it never learns about.
     *
     * The signal is `sql.type === 'boolean'`, which is how Contao recognises
     * such a column itself (`Widget::getEmptyValueByFieldType()`), and it is
     * identical in 5.7 and 6.0 — 115 columns in the stock DCA of both. A `sql`
     * given as a string is left alone: that form declares a text column, which
     * has no cast to be surprised by.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException listing every offending field
     */
    protected function refuseInvalidBooleans(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $offenders = [];

        foreach ($fields as $name => $value) {
            $sql = $GLOBALS['TL_DCA'][$table]['fields'][$name]['sql'] ?? null;

            if (!\is_array($sql) || 'boolean' !== ($sql['type'] ?? null)) {
                continue;
            }

            // Real booleans and the integers 0/1 are already the value the
            // column holds; only strings can carry a typo.
            if (\is_bool($value) || 0 === $value || 1 === $value) {
                continue;
            }

            if (\is_string($value) && \in_array($value, self::BOOLEAN_INPUTS, true)) {
                continue;
            }

            $offenders[] = \sprintf('%s=%s', $name, \is_scalar($value) ? (string) $value : \gettype($value));
        }

        if ([] === $offenders) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Not a boolean value for %s: %s. Nothing was written. Pass 1 or 0 '
            . '(an empty value is also accepted and means 0). Any other text is '
            . 'cast to true on Contao 6 and refused by the database on Contao 5 — '
            . 'neither does what the value says.',
            $table,
            implode('; ', $offenders),
        ));
    }

    /**
     * Refuse text for a field that stores a number or a point in time.
     *
     * Two kinds of field, one failure: `--set startTime=17:30` on an event ended
     * in `DriverException: Data truncated for column 'startTime'` (practical
     * test) — an integer column, and the database the only one to object.
     * Where the column is text, nothing objects at all: `tl_news.start` is a
     * `varchar(10)` holding a timestamp, and `--set start=2026-10-01` was stored
     * as that string, which Contao then compares with the current time.
     *
     *  - **integer columns** (`int`, `bigint`, …, string or Doctrine form)
     *  - **`rgxp` date, time, datim**, whatever the column — the back end's widget
     *    turns the typed date into a timestamp before it is stored, and `--set`
     *    writes the stored form (see RGXP_VALIDATORS)
     *
     * An empty value passes: it clears the field, as in the back end. For a date
     * the refusal names the timestamp the text stands for on this server, so the
     * caller can pass it without a second lookup.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException naming every offending field
     */
    protected function refuseNonNumericValues(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $offenders = [];

        foreach ($fields as $name => $value) {
            if (!\is_string($value) || '' === trim($value) || is_numeric(trim($value))) {
                continue;
            }

            $def  = $GLOBALS['TL_DCA'][$table]['fields'][$name] ?? null;
            $rgxp = \is_array($def) ? ($def['eval']['rgxp'] ?? null) : null;
            $time = \in_array($rgxp, ['date', 'time', 'datim'], true);

            if (!$time && !(\is_array($def) && self::isIntegerColumn($def['sql'] ?? null))) {
                continue;
            }

            $line = \sprintf('%s=%s', $name, $value);

            if ($time) {
                $stamp = strtotime($value);
                $line .= false !== $stamp
                    ? \sprintf(' (a Unix timestamp; "%s" is %d on this server, %s)', $value, $stamp, date('Y-m-d H:i', $stamp) . ' ' . date_default_timezone_get())
                    : ' (a Unix timestamp)';
            }

            $offenders[] = $line;
        }

        if ([] === $offenders) {
            return;
        }

        $hint = 'tl_calendar_events' === $table
            ? ' For an event, pass the day and time as --startDate/--endDate (YYYY-MM-DD) and --startTime/--endTime (HH:MM) instead; the stored times are derived from them.'
            : '';

        throw new \InvalidArgumentException(\sprintf(
            'Not a number for %s: %s. Nothing was written. These fields store a number, and a point in time as a Unix timestamp.%s',
            $table,
            implode('; ', $offenders),
            $hint,
        ));
    }

    /**
     * Whether a DCA `sql` definition is an integer column.
     */
    private static function isIntegerColumn(mixed $sql): bool
    {
        if (\is_array($sql)) {
            return \in_array($sql['type'] ?? null, ['integer', 'smallint', 'bigint'], true);
        }

        return \is_string($sql) && 1 === preg_match('/^\s*(tinyint|smallint|mediumint|int|integer|bigint)\b/i', $sql);
    }

    /**
     * The real column names of $table, or [] when they cannot be determined.
     *
     * `Database::getFieldNames()` is the very function `Model::save()` filters
     * against, so asking it is asking the thing that decides the outcome rather
     * than a second source that could disagree.
     *
     * Its own method so a test can answer for it: the static
     * `Database::getInstance()` needs a booted framework, and a rule about
     * column names should be testable without one.
     *
     * @return list<string>
     */
    protected function tableColumns(string $table): array
    {
        try {
            return array_values(\Contao\Database::getInstance()->getFieldNames($table));
        } catch (\Throwable) {
            // No answer is not the same as "no such column": if the database
            // cannot be reached the write fails on its own terms and says so.
            return [];
        }
    }

    /**
     * An empty `--set field=` becomes the empty value that column can hold.
     *
     * `--set teaser=` clears a text column and always worked. `--set addFile=`
     * did not: `tl_newsletter.addFile` is `['type' => 'boolean']`, and MySQL in
     * strict mode answers an empty string with *Incorrect integer value*. The
     * DBAL exception escaped uncaught — a stack trace and exit 255 out of a
     * command whose entire contract is a JSON result. Same syntax, two
     * outcomes, decided by a column type the caller cannot see.
     *
     * 🎯 **Contao already answers this, and it publishes the answer.**
     * `Widget::getEmptyValueByFieldType()` takes the DCA `sql` definition and
     * returns the empty value for that column: `null` where the column is
     * nullable, `0` for the integer family, `false` for `boolean`, `''`
     * otherwise. `DC_Table::save()` calls it for exactly this purpose.
     *
     * So this is not a rule of ours. Refusing the empty value instead — the
     * first instinct — would have made the CLI stricter than the back end at a
     * place where Contao has a considered answer and hands it over as a public
     * static method. No `protected` to reach around, no shape to guess.
     *
     * Because it returns `''` for string columns, it needs no special-casing:
     * running every empty value through it leaves text fields exactly as they
     * were.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    protected function convertEmptyValues(string $table, array $fields): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        foreach ($fields as $name => $value) {
            if ('' !== $value) {
                continue;
            }

            $sql = $GLOBALS['TL_DCA'][$table]['fields'][$name]['sql'] ?? null;
            if (null === $sql) {
                continue;
            }

            $fields[$name] = Widget::getEmptyValueByFieldType($sql);
        }

        return $fields;
    }

    /**
     * Input types whose widget stores a serialized array, independent of
     * `eval.multiple`. Counted in the DCA files of a stock 5.7.13 with all
     * optional bundles; `inputUnit`, `cud` and `chmod` have their own
     * conversion and are listed as a net under it.
     */
    private const STRUCTURED_INPUT_TYPES = StructuredFields::INPUT_TYPES;

    /**
     * Turn a JSON array or object into Contao's serialized form, for a field that
     * stores one (v0.16.0).
     *
     * Reads answer these fields as arrays since the same version, so what was read can
     * be written back: `--set 'modules=[{"mod":"66","col":"header","enable":"1"}]'`.
     * Values are stored as strings, as the back end's widgets submit them. An already
     * serialized value is left alone. A value that starts with `[` or `{` but is not
     * valid JSON is refused (v0.26.0) — until then it was left alone, and a list field
     * split it at the commas further down. `inputUnit` has its own JSON form in
     * convertInputUnitFields(). See StructuredFieldRoundTripTest.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    protected function convertJsonStructuredFields(string $table, array $fields): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }
        $dca = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];
        $invalid = [];

        foreach ($fields as $key => $value) {
            $def = $dca[$key] ?? null;

            if (!\is_string($value) || !\is_array($def) || 'inputUnit' === ($def['inputType'] ?? null) || !StructuredFields::storesArray($def)) {
                continue;
            }

            $trimmed = ltrim($value);
            if ('' === $trimmed || ('[' !== $trimmed[0] && '{' !== $trimmed[0])) {
                continue;
            }

            $decoded = json_decode($value, true);
            if (\is_array($decoded)) {
                // A page list as integers, like the comma form (castListValues()) and
                // Contao's picker. Until v0.16.0 JSON stored strings.
                $fields[$key] = 'pageTree' === ($def['inputType'] ?? null) && array_is_list($decoded)
                    ? serialize(array_map('intval', $decoded))
                    : serialize(self::stringLeaves($decoded));

                continue;
            }

            $invalid[] = \sprintf('%s=%s', $key, mb_strimwidth($value, 0, 60, '…'));
        }

        // 🔴 Measured with Windows PowerShell 5.1:
        // the shell dropped the double quotes of `--set 'listitems=["Eins","Zwei","Drei"]'`,
        // so `[Eins,Zwei,Drei]` arrived. Left alone, the comma conversion further down
        // split it into `['[Eins', 'Zwei', 'Drei]']` and the command answered ok —
        // the brackets became part of the content. A value that starts like JSON in a
        // field that stores an array is JSON or a mistake; it is never meant as a comma
        // list that happens to begin with a bracket. See StructuredFieldRoundTripTest.
        if ([] !== $invalid) {
            throw new \InvalidArgumentException(\sprintf(
                'Not valid JSON for %s: %s. Nothing was written. The value starts like a JSON '
                . 'list or object but does not parse — typically because the shell dropped the '
                . 'double quotes (Windows PowerShell 5.1 does that for native programs). Pass valid '
                . 'JSON, e.g. listitems=["a","b"]; the comma form a,b works only when no item '
                . 'starts with a bracket.',
                $table,
                implode(', ', $invalid),
            ));
        }

        return $fields;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private static function stringLeaves(array $data): array
    {
        foreach ($data as $k => $v) {
            $data[$k] = \is_array($v) ? self::stringLeaves($v) : (\is_scalar($v) ? (string) $v : $v);
        }

        return $data;
    }

    /**
     * Refuse a value that is not an array for a field whose widget stores one.
     *
     * 🔴 **Measured on Contao 5.7.13 (v0.11.0):** `layout update 25
     * --set modules=66` answered `{"status":"ok"}` and stored the string `66`.
     * The layout lost its module list and a page on it rendered nothing — with
     * no error anywhere. The back end cannot produce that: a `moduleWizard`
     * only ever submits an array.
     *
     * Runs after the conversions, so a short form that becomes an array
     * (`options="red|green"`) passes, and only what nothing could convert is
     * refused. `eval.multiple` is not covered on purpose: with `eval.csv` such
     * a field stores a comma-separated string. See StructuredValueRefusalTest.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException naming every field whose value is not an array
     */
    protected function refuseUnstructuredValues(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $offenders = [];

        foreach ($fields as $name => $value) {
            $type = $GLOBALS['TL_DCA'][$table]['fields'][$name]['inputType'] ?? null;

            if (!\in_array($type, self::STRUCTURED_INPUT_TYPES, true) || !\is_string($value) || '' === $value) {
                continue;
            }

            if (!\is_array(@unserialize($value, ['allowed_classes' => false]))) {
                $offenders[] = \sprintf('%s (%s)', $name, $type);
            }
        }

        if ([] === $offenders) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Not a structured value for %s: %s. Nothing was written. These widgets store '
            . 'a serialized PHP array — pass Contao\'s own form, e.g. modules='
            . 'a:1:{i:0;a:3:{s:3:"mod";s:2:"66";s:3:"col";s:6:"header";s:6:"enable";s:1:"1";}}.',
            $table,
            implode(', ', $offenders),
        ));
    }

    /**
     * `optionWizard` fields: a list of `{value, label}` pairs.
     *
     * `tl_form_field.options` holds
     * `a:2:{i:0;a:2:{s:5:"value";s:3:"mrs";s:5:"label";s:4:"Mrs.";}…}` — a
     * nested structure no one is going to type into a `--set`.
     *
     * 🎯 **This is the one place where inventing a short form is the right
     * call, and the reason is that the field is mandatory.** `select`, `radio`
     * and `checkbox` cannot be created without options, so "pass Contao's
     * serialized form" — the answer given for `tl_settings.allowedAttributes`,
     * which is optional and rarely touched — would mean those three types stay
     * uncreatable. The gap this command exists to close would still be there.
     *
     *   --set options="mrs=Mrs.|mr=Mr."     value and label
     *   --set options="red|green|blue"      label doubles as the value
     *
     * A value already in Contao's format is left alone, so re-running is a
     * no-op and a caller who does have the serialized form still works.
     *
     * Key order follows what is actually on disk (value, then label). Contao
     * reads these by key, so the order is cosmetic — but a record this bundle
     * writes should look like one the back end wrote.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    protected function convertOptionFields(string $table, array $fields): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }
        $dca = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];

        foreach ($fields as $key => $value) {
            if (!\is_string($value) || '' === $value) {
                continue;
            }
            if ('optionWizard' !== ($dca[$key]['inputType'] ?? null)) {
                continue;
            }
            if (\is_array(@unserialize($value, ['allowed_classes' => false]))) {
                continue; // already in Contao's format
            }

            $options = [];
            foreach (explode('|', $value) as $part) {
                $part = trim($part);
                if ('' === $part) {
                    continue;
                }

                $pos = strpos($part, '=');
                if (false === $pos) {
                    $options[] = ['value' => $part, 'label' => $part];
                    continue;
                }

                $options[] = [
                    'value' => trim(substr($part, 0, $pos)),
                    'label' => trim(substr($part, $pos + 1)),
                ];
            }

            if ([] !== $options) {
                $fields[$key] = serialize($options);
            }
        }

        return $fields;
    }

    /**
     * Whether a DCA `unique` value is already taken.
     *
     * `tl_user_group.name` and `tl_member_group.name` carry `eval.unique`, and
     * DC_Table refuses a duplicate in the back end. There is no unique index
     * behind it — the rule lives in the DCA alone — so a write path that goes
     * around DC_Table drops the rule with it. Two permission groups called
     * "Editors" is exactly the kind of thing nobody notices until the day it
     * matters which one a user is in.
     *
     * ⚠️ **Superseded by `refuseTakenUniqueValues()`, which runs
     * inside `convertFields()` and therefore covers create and update alike.**
     * Kept because a few create commands still call it directly; the checks
     * agree, so the duplicate is harmless — but new code should not add one.
     *
     * The note that used to stand here said an update-side check "would also
     * start rejecting renames that succeed today (`tl_page.alias` among them)".
     * That was wrong: `tl_page.alias` carries no `eval.unique` at all — page
     * aliases may repeat across roots and are checked by a `save_callback`.
     * Counting the DCAs settled it, and the objection had nothing behind it.
     */
    protected function valueTaken(string $modelClass, string $field, string $value): bool
    {
        return $modelClass::countBy($field, $value) > 0;
    }

    /**
     * Mandatory fields Contao would insist on for this record, and no others.
     *
     * 🎯 **A field is only mandatory where Contao actually shows it.** `DC_Table`
     * validates the fields of the *active* palette, so `eval.mandatory` is a
     * conditional rule, not a property of the field. `tl_module` has 113 fields
     * and twelve mandatory ones, yet 21 of its 45 types need nothing but a
     * name — reading the flags alone would produce a command nobody can call.
     *
     * Two levels, because Contao has two:
     *
     *  - **palette** — `palettes[$paletteKey]`, the fields shown for this record
     *    (for `tl_module` the key is the module type, elsewhere `default`)
     *  - **subpalette** — `subpalettes[$selector]`, shown only once the selector
     *    is switched on. `tl_news_archive.groups` is mandatory, but only for a
     *    protected archive; demanding it always would refuse every public one.
     *
     * This started as two separate checks — the palette rule in
     * `ModuleCreateCommand`, the subpalette rule in `MemberGroupCreateCommand` —
     * with a note that a third caller would be the moment to unify them rather
     * than guess at the shape early. The three parent tables were that caller.
     *
     * @param string       $paletteKey key in `palettes`, e.g. `default` or a module type
     * @param array<string, mixed> $fields  the `--set` fields
     * @param list<string> $handled    fields the command takes as its own options
     *
     * @return list<string>
     */
    public function missingMandatoryFields(string $table, string $paletteKey, array $fields, array $handled = []): array
    {
        $dca     = $GLOBALS['TL_DCA'][$table] ?? [];
        $visible = [];

        $palette = $dca['palettes'][$paletteKey] ?? null;
        if (\is_string($palette) && '' !== $palette) {
            $visible = array_map('trim', preg_split('/[;,]/', $palette) ?: []);
        }

        foreach ($dca['subpalettes'] ?? [] as $selector => $subPalette) {
            if (!\is_string($subPalette)) {
                continue;
            }

            // Only what the caller actually switched on. An untouched selector
            // means the subpalette is closed and its fields are not in play.
            $on = (string) ($fields[(string) $selector] ?? '');
            if ('' === $on || '0' === $on) {
                continue;
            }

            $visible = [...$visible, ...array_map('trim', explode(',', $subPalette))];
        }

        $missing = [];
        foreach ($dca['fields'] ?? [] as $field => $definition) {
            $field = (string) $field;

            if (\in_array($field, $handled, true) || empty($definition['eval']['mandatory'])) {
                continue;
            }
            if (!\in_array($field, $visible, true)) {
                continue;
            }
            if ('' === (string) ($fields[$field] ?? '')) {
                $missing[] = $field;
            }
        }

        return array_values(array_unique($missing));
    }

    /**
     * Store a multi-value field the way Contao stores it: a serialized array.
     *
     * A DCA field with `eval.multiple` holds `a:1:{i:0;s:1:"1";}`, not `1`.
     * Passing `--set news_archives=1` wrote the bare string, and
     * `StringUtil::deserialize()` hands a non-array straight back — so the
     * module had an archive that was not a list of archives, and read as empty
     * wherever Contao iterated it. Nothing failed; it just did nothing.
     *
     * Comma-separated input becomes a list: `--set news_archives=1,3` stores
     * both. A value that already unserializes to an array is left alone, so a
     * caller passing Contao's own format still works and re-running is a no-op.
     * Empty values are left alone too — an unset multiple is `''` in the
     * database, not an empty array, and inventing one would be a change nobody
     * asked for.
     *
     * `fileTree` fields are skipped: convertFileTreeFields() already serializes
     * their `multiple` form, and it has to convert the UUIDs on the way.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    protected function convertMultipleFields(string $table, array $fields): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }
        $dca = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];

        foreach ($fields as $key => $value) {
            if (!\is_string($value) || '' === $value) {
                continue;
            }
            $def = $dca[$key] ?? null;
            if (null === $def || 'fileTree' === ($def['inputType'] ?? null)) {
                continue;
            }

            // `eval.multiple` covers the checkbox-style fields. It does not cover
            // the permission widgets: `tl_user_group.cud` and `tl_page.chmod`
            // store a flat serialized list exactly like a multiple field, but
            // carry no `multiple` flag — the widget itself is the list. As Contao
            // stores them: cud is a:60:{i:0;s:21:"tl_form_field::create";…},
            // chmod is a:9:{i:0;s:2:"u1";…}.
            $storesArray = ($def['eval']['multiple'] ?? false)
                || \in_array($def['inputType'] ?? null, self::ARRAY_INPUT_TYPES, true);

            if (!$storesArray) {
                continue;
            }
            if (\is_array(@unserialize($value, ['allowed_classes' => false]))) {
                continue; // already in Contao's format
            }

            $parts = array_values(array_filter(
                array_map('trim', explode(',', $value)),
                static fn (string $part): bool => '' !== $part,
            ));

            if ([] !== $parts) {
                $fields[$key] = serialize($this->castListValues($def, $parts));
            }
        }

        return $fields;
    }

    /**
     * The element type Contao's own widget would have stored.
     *
     * Almost every list is a list of strings, but `pageTree` is not: its
     * validator runs `array_map('\intval', …)`, so a page mount reaches the
     * database as `a:1:{i:0;i:1;}` and not `a:1:{i:0;s:1:"1";}`.
     *
     * Measured rather than assumed. Of every widget in
     * core-bundle, exactly two cast to int at all — `PageTree` and `Picker` —
     * and `Picker` only does so on its single-value branch: a comma-separated
     * Picker list stays strings. So the rule is `pageTree` plus `multiple`,
     * and nothing else.
     *
     * Both forms read the same today, because every consumer compares loosely
     * (`array_intersect` in BackendAccessVoter, `in_array(…, false)` for
     * groups). Matching the format anyway is the point of this bundle: a record
     * it writes should be indistinguishable from one the back end wrote.
     *
     * @param array<string, mixed> $definition DCA field definition
     * @param list<string>         $parts
     *
     * @return list<int>|list<string>
     */
    private function castListValues(array $definition, array $parts): array
    {
        if ('pageTree' !== ($definition['inputType'] ?? null)) {
            return $parts;
        }

        return array_map('intval', $parts);
    }

    protected function convertFileTreeFields(string $table, array $fields): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }
        $dca = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];

        foreach ($fields as $key => $value) {
            if (!\is_string($value) || ($dca[$key]['inputType'] ?? null) !== 'fileTree') {
                continue;
            }
            $multiple = (bool) ($dca[$key]['eval']['multiple'] ?? false);

            // An empty JSON list clears the field, as '' does. Left raw, the text
            // "[]" would be stored and answered ok (before v0.24.0).
            if ($multiple && [] === json_decode(trim($value), true)) {
                $fields[$key] = '';
                continue;
            }

            $fields[$key] = $this->uuidStringsToBin($value, $multiple);
        }

        return $fields;
    }

    /**
     * @param string $value    single UUID, or comma-separated list for multiple
     * @param bool   $multiple whether the DCA field stores an array of UUIDs
     */
    private function uuidStringsToBin(string $value, bool $multiple): string
    {
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

        if (!$multiple) {
            $single = trim($value);
            return preg_match($pattern, $single) ? StringUtil::uuidToBin($single) : $value;
        }

        // Stored form: converted element by element, never split at commas.
        $stored = self::serializedFileList($value);

        if (\is_array($stored)) {
            return serialize($stored);
        }

        if (false === $stored) {
            return $value;
        }

        $bins = [];
        foreach (self::fileTreeParts($value) as $part) {
            $part = trim($part);
            if ($part !== '' && preg_match($pattern, $part)) {
                $bins[] = StringUtil::uuidToBin($part);
            }
        }

        // Nothing looked like a UUID → leave the raw value untouched rather
        // than clobbering the field with an empty serialized array.
        return $bins === [] ? $value : serialize($bins);
    }

    /**
     * The parts of a multiple fileTree value: a JSON list, as reads answer it
     * since v0.2.15, or the comma form.
     *
     * @return list<string>
     */
    private static function fileTreeParts(string $value): array
    {
        $trimmed = trim($value);

        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);

            if (\is_array($decoded) && array_is_list($decoded)) {
                return array_map(static fn (mixed $v): string => \is_scalar($v) ? trim((string) $v) : '', $decoded);
            }
        }

        return array_map('trim', explode(',', $value));
    }

    /**
     * A serialized multiple fileTree value, read as Contao reads it.
     *
     * Accepted only as a plain list in exactly the form `serialize()` writes,
     * each element a UUID: binary as stored, or text. Anything else that
     * unserializes — text after the array, a map, an element that is no UUID —
     * reads differently in Contao than its comma parts suggest, so it is
     * neither split at commas nor stored (before v1.16.2 both happened).
     *
     * @return list<string>|false|null the binary UUIDs; false for serialized
     *                                 text in any other form; null when the
     *                                 value is not serialized
     */
    private static function serializedFileList(string $value): array|false|null
    {
        $stored = @unserialize($value, ['allowed_classes' => false]);

        if (!\is_array($stored)) {
            return null;
        }

        if (!array_is_list($stored) || serialize($stored) !== $value) {
            return false;
        }

        $bins = [];

        foreach ($stored as $item) {
            if (!\is_string($item)) {
                return false;
            }

            // D: "$" alone also matches before a final newline, and the
            // conversion of such an element fails.
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $item)) {
                $bins[] = StringUtil::uuidToBin($item);
            } elseif (Validator::isBinaryUuid($item)) {
                $bins[] = $item;
            } else {
                return false;
            }
        }

        return $bins;
    }

    /**
     * Refuse a fileTree value that would not resolve to a file.
     *
     * 🔴 **Measured on Contao 5.7.13 with v0.23.0:**
     * `layout update 2 --set 'external=["7cb2d18f-…"]'` answered
     * `{"status":"ok"}` and stored the JSON text. The layout never linked its
     * stylesheet. The JSON list was what `layout read` answered for the field,
     * so the read value could not be written back, and nothing said so.
     *
     * Checked on the raw input, like the other refusals: the conversion drops
     * a part that is not a UUID, so afterwards a half-wrong list looks valid.
     * Accepted: a UUID (single), a list of UUIDs as JSON or comma form, the
     * binary or serialized form already stored (serialized only as
     * serializedFileList() reads it). See FileTreeValueRefusalTest.
     *
     * @param array<string, mixed> $fields
     *
     * @throws \InvalidArgumentException naming every field and the parts that are not UUIDs
     */
    protected function refuseInvalidFileTreeValues(string $table, array $fields): void
    {
        if ([] === $fields) {
            return;
        }

        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }

        $pattern   = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
        $offenders = [];

        foreach ($fields as $name => $value) {
            $def = $GLOBALS['TL_DCA'][$table]['fields'][$name] ?? null;

            if (!\is_array($def) || 'fileTree' !== ($def['inputType'] ?? null) || !\is_string($value) || '' === trim($value)) {
                continue;
            }

            if (!($def['eval']['multiple'] ?? false)) {
                if (!preg_match($pattern, trim($value)) && !Validator::isBinaryUuid($value)) {
                    $offenders[] = \sprintf('%s ("%s")', $name, $value);
                }

                continue;
            }

            $stored = self::serializedFileList($value);

            if (\is_array($stored)) {
                continue;
            }

            if (false === $stored) {
                $offenders[] = \sprintf('%s (serialized, but not a plain list of file UUIDs)', $name);

                continue;
            }

            $bad = array_filter(self::fileTreeParts($value), static fn (string $p): bool => !preg_match($pattern, $p));

            if ([] !== $bad) {
                $offenders[] = \sprintf('%s ("%s")', $name, implode('", "', $bad));
            }
        }

        if ([] === $offenders) {
            return;
        }

        throw new \InvalidArgumentException(\sprintf(
            'Not a file UUID for %s: %s. Nothing was written. fileTree fields take UUIDs — '
            . 'one, or for a list a JSON array ["<uuid>", …] or "<uuid>,<uuid>". '
            . 'contao:file:read answers a file\'s UUID.',
            $table,
            implode(', ', $offenders),
        ));
    }

    /**
     * Serialize Contao "inputUnit" fields (e.g. tl_content.headline,
     * tl_news.headline) into their canonical {value, unit} storage form.
     *
     * Contao stores these as a serialized {value, unit} pair. This writes value
     * first, as the column's SQL default does (a:2:{s:5:"value";...;s:4:"unit";...}).
     * Records saved in the back end usually hold unit first, and Contao reads
     * both by key, so the order carries no meaning. The unit is resolved in
     * this order:
     *   1. a companion "<field>_unit" key in the --set payload
     *   2. a JSON object value {"unit":"h1","value":"..."} given as the field
     *   3. the unit of the record's current value (update path, via $record)
     *   4. $defaultUnit, or — when a command passes none, as convertFields() does
     *      for every write since v0.12.0 — the unit in the field's SQL default,
     *      else the first option
     * A value that already is a {value, unit} pair is left alone. A value that
     * starts with "{" (not "{{") but is not the JSON object of (2) is refused
     * (since v1.18.2).
     * A unit the caller gives (1 or 2) that the field's DCA options do not list
     * is refused (since v0.11.0). A stored or default unit that is not listed
     * falls back to the default, as before. Companion "<field>_unit" keys are consumed so
     * they never reach the model as unknown columns.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    /**
     * The unit an `inputUnit` field's SQL default declares, or '' if none.
     *
     * Contao keeps it there — `tl_module.headline` declares
     * `default 'a:2:{s:5:"value";s:0:"";s:4:"unit";s:2:"h2";}'` — and writes it
     * when the back end creates a record. Both forms are read: the SQL string of
     * Contao 5 and the `['default' => …]` array. '' lets the caller fall through
     * to the field's first option.
     *
     * @param array<string, mixed> $def
     */
    private function sqlDefaultUnit(array $def): string
    {
        $sql     = $def['sql'] ?? null;
        $default = null;

        if (\is_array($sql) && \is_string($sql['default'] ?? null)) {
            $default = $sql['default'];
        } elseif (\is_string($sql) && preg_match("/\\bdefault\\s+'((?:[^'\\\\]|\\\\.|'')*)'/i", $sql, $m)) {
            $default = stripslashes(str_replace("''", "'", $m[1]));
        }

        if (null === $default || '' === $default) {
            return '';
        }

        $pair = @unserialize($default, ['allowed_classes' => false]);

        return \is_array($pair) && \is_string($pair['unit'] ?? null) ? $pair['unit'] : '';
    }

    protected function convertInputUnitFields(string $table, array $fields, ?string $defaultUnit = null, ?object $record = null): array
    {
        if (!isset($GLOBALS['TL_DCA'][$table]['fields'])) {
            Controller::loadDataContainer($table);
        }
        $dca = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];

        // A unit without its value: `--set headline_unit=h1` changes the level of
        // the stored headline. Until v0.16.0 the companion key was consumed below
        // and the command answered "ok" with nothing written.
        // The stored value is carried over as the JSON form, so the steps below
        // treat it like any caller-given value — the unit check included.
        foreach ($fields as $key => $value) {
            if (!\is_string($key) || !str_ends_with($key, '_unit')) {
                continue;
            }
            $base = substr($key, 0, -5);
            if (($dca[$base]['inputType'] ?? null) !== 'inputUnit' || \array_key_exists($base, $fields)) {
                continue;
            }

            // An empty unit on its own names nothing to write. It was consumed
            // below and answered "ok" with `updated: []`. The console passes
            // strings only; null or a number from a caller in code is no unit
            // either, and spaces are empty (a field without options stored " ").
            if (!\is_string($value) || '' === trim($value)) {
                $allowed = $this->optionValues($dca[$base]) ?? [];
                throw new \InvalidArgumentException(\sprintf(
                    'For %s, %s %s: name a unit%s. Nothing was written.',
                    $table,
                    $key,
                    null === $value || \is_string($value) ? 'is empty' : 'is not a unit name',
                    [] === $allowed ? '' : ' (allowed: ' . implode(', ', array_map('strval', $allowed)) . ')',
                ));
            }

            $stored = null === $record ? null : ($record->$base ?? null);
            $prev   = \is_string($stored) && '' !== $stored ? @unserialize($stored, ['allowed_classes' => false]) : null;

            $fields[$base] = json_encode(['value' => \is_array($prev) ? (string) ($prev['value'] ?? '') : '']);
        }

        foreach ($fields as $key => $value) {
            if (!\is_string($key) || str_ends_with($key, '_unit')) {
                continue; // companion keys are handled alongside their base field
            }
            if (($dca[$key]['inputType'] ?? null) !== 'inputUnit' || !\is_string($value)) {
                continue;
            }

            // Already a pair — converted by the command before convertFields(),
            // or given in Contao's own form. Wrapping it again would store the
            // serialized string as the value. See InputUnitCentralConversionTest.
            $pair = @unserialize($value, ['allowed_classes' => false]);
            if (\is_array($pair) && \array_key_exists('value', $pair)) {
                // A pair carries its own unit. A companion next to it was dropped
                // without a word and the command answered "ok". The command's own
                // first pass consumes its companions, so only a caller's reaches here.
                $unitKey = $key . '_unit';
                if (\is_string($fields[$unitKey] ?? null) && '' !== trim($fields[$unitKey])) {
                    throw new \InvalidArgumentException(\sprintf(
                        'For %s, %s is given next to %s in its stored form, which carries its own unit: send %s as text or as {"value", "unit"} JSON. Nothing was written.',
                        $table,
                        $unitKey,
                        $key,
                        $key,
                    ));
                }
                continue;
            }

            // The allowed units as Contao reads them: the values of a list, the keys
            // of an associative array — the same as refuseInvalidOptions(). Until
            // v0.16.0 the raw array was compared, which refused `['h1' => 'Heading 1']`.
            $options = $this->optionValues($dca[$key]) ?? [];
            $val     = $value;
            $unit    = null;
            $fieldDefault = $defaultUnit ?? $this->sqlDefaultUnit($dca[$key]);

            // (2) the value itself is a {"unit","value"} JSON object.
            // NOTE: json_decode() + is_array() instead of json_validate(), which
            // only exists from PHP 8.3 — this bundle supports PHP ^8.2. If the
            // minimum PHP requirement is ever raised to 8.3+, this can be
            // simplified with json_validate() before decoding.
            $decoded  = json_decode($value, true);
            $jsonPair = \is_array($decoded) && \array_key_exists('value', $decoded);

            // A value that starts like a JSON object but is not the {"value", "unit"}
            // form is refused (v1.18.2). Windows PowerShell 5.1 drops the inner double
            // quotes of `--set 'headline={"value":"Titel","unit":"h1"}'`, so
            // `{value:Titel,unit:h1}` arrived; it was stored as the headline text with
            // the stored or default unit and the command answered ok. Insert tags (`{{…}}`) are
            // text and pass, as the {"value", …} form does.
            $trimmed = ltrim($value);
            if (!$jsonPair && str_starts_with($trimmed, '{') && !str_starts_with($trimmed, '{{')) {
                throw new \InvalidArgumentException(\sprintf(
                    'Not valid JSON for %s: %s=%s. Nothing was written. The value starts like a '
                    . '{"value", "unit"} object but is not one — typically because the shell dropped '
                    . 'the double quotes (Windows PowerShell 5.1 does that for native programs). Pass '
                    . 'valid JSON, e.g. %s={"value":"…","unit":"…"}, or the text alone with %s_unit '
                    . 'next to it. A text that starts with "{" goes in the JSON form as well.',
                    $table,
                    $key,
                    mb_strimwidth($value, 0, 60, '…'),
                    $key,
                    $key,
                ));
            }

            if ($jsonPair) {
                $val  = (string) $decoded['value'];
                // An empty unit is no unit: the record's unit stays (3). Until
                // v1.12.0 '' skipped (3) and reset the level to the default.
                $unit = isset($decoded['unit']) && '' !== trim((string) $decoded['unit']) ? (string) $decoded['unit'] : null;
            }

            // (1) explicit companion "<field>_unit" wins
            $unitKey = $key . '_unit';
            if (\array_key_exists($unitKey, $fields) && \is_string($fields[$unitKey]) && '' !== trim($fields[$unitKey])) {
                $unit = $fields[$unitKey];
            }

            // A unit the caller named — companion key or JSON — is refused when
            // the DCA does not list it. Until v0.10.0 it was silently replaced
            // by the default and answered "ok" (measured).
            // Only the caller's own unit: a stored or default unit that is not
            // listed still falls back below, so old data cannot make a record
            // unwritable.
            if (null !== $unit && '' !== $unit && !empty($options) && !\in_array($unit, $options, true)) {
                throw new \InvalidArgumentException(\sprintf(
                    'Not an allowed unit for %s: %s=%s (allowed: %s). Nothing was written.',
                    $table,
                    $unitKey,
                    $unit,
                    implode(', ', array_map('strval', $options)),
                ));
            }

            // (3) preserve the record's existing unit on update
            if (null === $unit && null !== $record) {
                $current = $record->$key ?? null;
                if (\is_string($current) && '' !== $current) {
                    $prev = @unserialize($current, ['allowed_classes' => false]);
                    if (\is_array($prev) && isset($prev['unit']) && \is_string($prev['unit'])) {
                        $unit = $prev['unit'];
                    }
                }
            }

            // (4) fall back to the default
            if (null === $unit || '' === $unit) {
                $unit = $fieldDefault;
            }

            // validate against the DCA options; invalid → default (or first option)
            if (!empty($options) && !\in_array($unit, $options, true)) {
                $unit = \in_array($fieldDefault, $options, true) ? $fieldDefault : (string) $options[0];
            }

            $fields[$key] = serialize(['value' => $val, 'unit' => $unit]);
        }

        // Drop consumed / orphan "<field>_unit" companion keys for inputUnit
        // fields so they are never written as (non-existent) columns.
        foreach (array_keys($fields) as $k) {
            if (\is_string($k) && str_ends_with($k, '_unit')
                && ($dca[substr($k, 0, -5)]['inputType'] ?? null) === 'inputUnit'
            ) {
                unset($fields[$k]);
            }
        }

        return $fields;
    }

    /**
     * Which `tl_log` action a command's entries carry. GENERAL matches what
     * Contao writes for record changes; the file commands override this with
     * ContaoContext::FILES so the back end's action filter keeps working.
     */
    protected function systemLogAction(): string
    {
        return ContaoContext::GENERAL;
    }

    /**
     * The line shown in the back end's log list.
     *
     * Deliberately the raw payload rather than prose: the same success data the
     * caller already gets, so the log never says something different from what
     * the command returned. Prose would mean 30+ hand-written strings, each one
     * a chance to drift from the record it describes.
     */
    protected function systemLogText(array $data): string
    {
        return trim(sprintf(
            '%s %s',
            (string) $this->getName(),
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        ));
    }

    /**
     * Write the audit rows for one changed record, without answering the caller.
     *
     * Split out from outputSuccess() for the bulk path: `--ids` touches N records
     * and must leave the same per-record trail a single update leaves — that trail
     * is the whole reason writes go through the console rather than SQL — while
     * the caller gets one summary instead of N lines.
     */
    protected function logSuccess(array $data): void
    {
        $this->logger->info('contao-ai-core-bundle audit', [
            'command'  => $this->getName(),
            'user'     => $this->resolveOperator(),
            'payload'  => $data,
        ]);
        // Above goes to var/logs (and in a Managed Edition often nowhere at all);
        // this is the entry an editor can actually find, under System > System log.
        $this->systemLog?->write(
            $this->systemLogText($data),
            (string) $this->getName(),
            $this->resolveOperator(),
            $this->systemLogAction(),
        );
    }

    protected function outputSuccess(array $data): void
    {
        // The new record's ID was used before, and that record's versions are still
        // there. Said here because `version restore` refuses them and a caller should
        // not have to find out that way.
        if ([] !== $this->earlierVersions) {
            $data['earlierVersions'] = $this->earlierVersions;
        }

        if (null !== $this->aliasWarning) {
            $data['aliasWarning'] = $this->aliasWarning;
        }

        // A hint, not a refusal — what Contao's back end shows under the alias field.
        if ([] !== $this->routeConflicts) {
            $data['routeConflicts'] = $this->routeConflicts;
        }

        // Contao's HTML filter removes disallowed tags and attributes without a word;
        // said here, so a caller knows the stored text differs from what it sent.
        if ([] !== ($sanitized = $this->inputEncoding()->drainSanitized())) {
            $data['sanitized'] = $sanitized;
        }

        $this->logSuccess($data);
        $this->output->writeln(json_encode(['status' => 'ok'] + $this->withCacheReport($data), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    protected function outputError(string $message, int $code = 1): int
    {
        $this->output->writeln(json_encode([
            'status'  => 'error',
            'message' => $message,
            'code'    => $code,
        ] + $this->callbackMessages(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        return Command::FAILURE;
    }
}
