<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Service\Cloner;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\NewsArchiveModel;
use Contao\NewsModel;
use Contao\UserModel;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Translation\TranslatorInterface;
use Webwerkwien\ContaoAiCoreBundle\Service\Copier\CopyLabel;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\DcaCallbacks;
use Webwerkwien\ContaoAiCoreBundle\Service\VersionManager;

/**
 * Clones a tl_news_archive container plus all its tl_news children inside a
 * single DB transaction. Per-record version snapshots are written for the
 * archive AND every cloned news record (operator stamped) so the audit-trail
 * matches what the regular Contao backend produces on edit.
 *
 * Modifications-Allow-List: only `title` is overridable on the clone target
 * for now. Permission-related columns (protected, groups, jumpTo) stay verbatim
 * from the source so an editor can't escalate access by cloning a public
 * archive into a different group context. Open up later as use-cases appear.
 */
class NewsArchiveCloner implements EntityClonerInterface
{
    use CopiesSourceRows;
    use GeneratesUniqueAlias;
    use ClonesContentSubtree;
    use FiltersModifications;

    /**
     * Field allow-list for the `modifications` payload when cloning the
     * tl_news_archive root. Anything else is silently ignored.
     */
    private const ALLOWED_ARCHIVE_MODIFICATIONS = ['title'];

    private readonly CopyLabel $copyLabel;

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly VersionManager $versionManager,
        private readonly ?DcaCallbacks $dcaCallbacks = null,
        ?TranslatorInterface $translator = null,
    ) {
        $this->copyLabel = new CopyLabel($framework, $translator);
    }

    public function supports(string $table): bool
    {
        return 'tl_news_archive' === $table;
    }

    public function clone(int $sourceId, array $modifications, string $operator, array $options = []): array
    {
        // News archives have no container-of-container hierarchy — `recursive`
        // is ignored. Signature compatibility with the interface extension.
        $this->framework->initialize();

        $source = NewsArchiveModel::findById($sourceId);
        if (null === $source) {
            throw new \InvalidArgumentException(\sprintf('News-Archiv %d nicht gefunden.', $sourceId));
        }

        ['accepted' => $filteredMods, 'ignored' => $ignoredMods] = $this->partitionModifications(
            $modifications,
            self::ALLOWED_ARCHIVE_MODIFICATIONS,
            'tl_news_archive',
        );

        $authorId = $this->resolveAuthorId($operator);

        // Atomic cascade: archive + all children commit together or not at all.
        return $this->connection->transactional(function () use ($source, $sourceId, $filteredMods, $ignoredMods, $operator, $authorId): array {
            $newArchiveId = $this->cloneArchiveRow($source, $filteredMods, $operator);
            $this->versionManager->createInitialVersion('tl_news_archive', $newArchiveId, $operator);

            $count    = 0;
            $contents = 0;
            $children = NewsModel::findBy('pid', $sourceId);
            if (null !== $children) {
                foreach ($children as $child) {
                    $newChildId = $this->cloneNewsRow($child, $newArchiveId, $authorId);
                    $this->versionManager->createInitialVersion('tl_news', $newChildId, $operator);
                    ++$count;

                    // 🔴 Content elements under the child used to never be copied along.
                    // The delete path cascades them (RecordCascadeCollector: "tl_content
                    // hangs under articles, news and events"), the clone left them behind
                    // and still reported success.
                    $contents += $this->cloneContentSubtree((int) $child->id, $newChildId, 'tl_news', $operator);
                    $this->dcaCallbacks?->copy('tl_news', $newChildId, (int) $child->id);
                }
            }

            // The root last, as DC_Table::copy() does (v1.4.0).
            $this->dcaCallbacks?->copy('tl_news_archive', $newArchiveId, $sourceId);

            return [
                'id'    => $newArchiveId,
                'table' => 'tl_news_archive',
                'count' => $count,
                // Reported separately, so that an empty count stands out
                'contents' => $contents,
                // Overrides this cloner refused. Empty on a clean call; never omitted.
                'ignored_modifications' => $ignoredMods,
            ];
        });
    }

    /**
     * @param array<string, scalar|null> $modifications
     */
    private function cloneArchiveRow(NewsArchiveModel $source, array $modifications, string $operator): int
    {
        $clone = new NewsArchiveModel();
        $this->copySourceRow($clone, $this->fetchSourceRow('tl_news_archive', (int) $source->id));
        $clone->tstamp = time();

        foreach ($modifications as $key => $value) {
            $clone->$key = (string) $value;
        }
        if (!isset($modifications['title'])) {
            $clone->title = $this->copyLabel->mark((string) ($source->title ?? ''), $operator);
        }

        $clone->save();
        return (int) $clone->id;
    }

    private function cloneNewsRow(NewsModel $source, int $newArchiveId, int $authorId): int
    {
        $clone = new NewsModel();
        $this->copySourceRow($clone, $this->fetchSourceRow('tl_news', (int) $source->id));
        $clone->tstamp    = time();
        $clone->pid       = $newArchiveId;
        $clone->author    = $authorId;
        // Cloned children land as drafts — operator should review/translate
        // before publishing. Matches NewsCreateCommand's default.
        $clone->published = '0';
        // 🔴 Used to have no uniqueness check. Model::save()
        // does not run the DCA save_callback, so Contao's own
        // alias check never ran — and `tl_news.alias` carries `unique=>true` along with
        // `doNotCopy=>true`. Two records with `sommerfest`, and which one an
        // alias lookup hits is decided by row order.
        $clone->alias     = $this->uniqueAlias(
            'tl_news',
            $this->extractHeadlineValue((string) ($source->headline ?? '')),
        );

        $clone->save();
        return (int) $clone->id;
    }

    /**
     * tl_news.headline is the input-unit serialized payload `{unit, value}`.
     * Extract the human value for alias generation; fall back to the raw
     * string if it is not a serialized array (shouldn't happen, but defensive).
     */
    private function extractHeadlineValue(string $serialized): string
    {
        if ('' === $serialized) {
            return '';
        }
        $decoded = @unserialize($serialized, ['allowed_classes' => false]);
        if (\is_array($decoded) && isset($decoded['value'])) {
            return (string) $decoded['value'];
        }
        return $serialized;
    }

    /**
     * Resolve the Contao user id for the operator name. Mirrors
     * AbstractWriteCommand::resolveAuthorId so the cloned children get the
     * same author the editor would see when creating one manually via the
     * agent.
     */
    private function resolveAuthorId(string $operator): int
    {
        if ('' === $operator) {
            return 1;
        }
        if (!class_exists(UserModel::class)) {
            return 1;
        }
        $user = UserModel::findOneBy('username', $operator);
        return $user ? (int) $user->id : 1;
    }
}
