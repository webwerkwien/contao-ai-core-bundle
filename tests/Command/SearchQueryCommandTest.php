<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Tests\Command;

use Contao\CoreBundle\Framework\ContaoFramework;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Webwerkwien\ContaoAiCoreBundle\Command\SearchQueryCommand;

/**
 * contao:search:query on an installation with and without the search tables.
 *
 * With indexing disabled, Contao (from 5.3.55 and 5.7.18 on) drops the DCA of tl_search,
 * tl_search_index and tl_search_term, so `contao:migrate --with-deletes` removes the
 * tables. The exception comes from a real SQLite connection, not from a double.
 */
class SearchQueryCommandTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Needs pdo_sqlite.');
        }

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    public function testFindsAPageByAnIndexedWord(): void
    {
        $this->createSearchTables();
        $this->connection->insert('tl_search', ['id' => 1, 'url' => 'https://example.com/contact', 'title' => 'Contact', 'language' => 'en', 'tstamp' => 1]);
        $this->connection->insert('tl_search_term', ['id' => 5, 'term' => 'contact']);
        $this->connection->insert('tl_search_index', ['pid' => 1, 'termId' => 5]);

        [$exitCode, $answer] = $this->query('contact');

        self::assertSame(0, $exitCode);
        self::assertSame(1, $answer['count']);
        self::assertSame('https://example.com/contact', $answer['results'][0]['url']);
    }

    public function testAnEmptyIndexIsAnEmptyAnswerAndNoError(): void
    {
        $this->createSearchTables();

        [$exitCode, $answer] = $this->query('contact');

        self::assertSame(0, $exitCode);
        self::assertSame(0, $answer['count']);
    }

    public function testMissingSearchTablesAreNamedAsSuch(): void
    {
        [$exitCode, $answer] = $this->query('contact');

        self::assertSame(1, $exitCode);
        self::assertSame('error', $answer['status']);
        self::assertStringContainsString('no search index', $answer['message']);
        self::assertStringContainsString('contao:content:find', $answer['message']);
        self::assertStringNotContainsString('TableNotFoundException', $answer['message']);
        self::assertStringNotContainsString('SQLSTATE', $answer['message']);
    }

    public function testOneMissingSearchTableIsEnough(): void
    {
        $this->createSearchTables();
        $this->connection->executeStatement('DROP TABLE tl_search_term');

        [$exitCode, $answer] = $this->query('contact');

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('at least one of the tables', $answer['message']);
    }

    /**
     * Any other database error stays what it is: naming a missing index would mislead.
     */
    public function testAnotherDatabaseErrorIsNotReportedAsAMissingIndex(): void
    {
        $this->createSearchTables();
        $this->connection->executeStatement('ALTER TABLE tl_search DROP COLUMN url');

        [$exitCode, $answer] = $this->query('contact');

        self::assertSame(1, $exitCode);
        self::assertStringNotContainsString('no search index', $answer['message']);
    }

    private function createSearchTables(): void
    {
        $this->connection->executeStatement('CREATE TABLE tl_search (id INTEGER PRIMARY KEY, url TEXT, title TEXT, language TEXT, tstamp INTEGER)');
        $this->connection->executeStatement('CREATE TABLE tl_search_index (pid INTEGER, termId INTEGER)');
        $this->connection->executeStatement('CREATE TABLE tl_search_term (id INTEGER PRIMARY KEY, term TEXT)');
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private function query(string $word): array
    {
        $tester = new CommandTester(new SearchQueryCommand($this->createMock(ContaoFramework::class), $this->connection));
        $exitCode = $tester->execute(['query' => $word]);

        return [$exitCode, json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR)];
    }
}
