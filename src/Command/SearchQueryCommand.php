<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Command;

use Contao\CoreBundle\Framework\ContaoFramework;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'contao:search:query', description: 'Search the Contao fulltext search index: pages, never one with noindex; for elements by their text use contao:content:find')]
class SearchQueryCommand extends AbstractReadCommand
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('query', InputArgument::REQUIRED, 'Search query');
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Max results (default: 20)', 20);
    }

    protected function doExecute(): int
    {
        $this->framework->initialize();
        $query = $this->input->getArgument('query');
        $limit = (int) $this->input->getOption('limit');

        try {
            $results = $this->connection->fetchAllAssociative(
                'SELECT s.id, s.url, s.title, s.language, s.tstamp
                 FROM tl_search s
                 INNER JOIN tl_search_index i ON i.pid = s.id
                 INNER JOIN tl_search_term t ON t.id = i.termId
                 WHERE t.term LIKE :query
                 GROUP BY s.id
                 ORDER BY s.tstamp DESC
                 LIMIT :limit',
                ['query' => '%' . $query . '%', 'limit' => $limit],
                ['limit' => ParameterType::INTEGER],
            );
        } catch (TableNotFoundException) {
            // An error, not an empty answer: "0 results" would read as "no page mentions it".
            return $this->outputError('This installation has no search index: at least one of the tables tl_search, tl_search_index and tl_search_term is missing. Contao drops them from its schema when search indexing is disabled. To find content elements by their text, use contao:content:find.');
        }

        $this->outputRecord(['query' => $query, 'count' => count($results), 'results' => $results]);
        return Command::SUCCESS;
    }
}
