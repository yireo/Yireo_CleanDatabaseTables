<?php
declare(strict_types=1);

namespace Yireo\CleanDatabaseTables\Test\Integration\Console\Command;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanDatabaseTables\Console\Command\ListDatabaseTables;

#[DbIsolation(false)]
class ListDatabaseTablesTest extends TestCase
{
    private const TEMPORARY_TABLE = 'yireo_cleandatabasetables_list_test';

    private string $tableName;

    protected function setUp(): void
    {
        $this->tableName = Bootstrap::getObjectManager()->get(ResourceConnection::class)
            ->getTableName(self::TEMPORARY_TABLE);
        $this->getConnection()->dropTable($this->tableName);
    }

    protected function tearDown(): void
    {
        $this->getConnection()->dropTable($this->tableName);
    }

    public function testListsTables(): void
    {
        $tableName = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getTableName('core_config_data');

        $commandTester = $this->executeCommand();

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertContains($tableName, $this->getListedTables($commandTester));
    }

    public function testOutputMatchesTablesOfDatabase(): void
    {
        $commandTester = $this->executeCommand();

        $this->assertSame($this->getConnection()->getTables(), $this->getListedTables($commandTester));
    }

    public function testListsNewTableUntilItIsDropped(): void
    {
        $connection = $this->getConnection();
        $table = $connection->newTable($this->tableName)
            ->addColumn('id', Table::TYPE_INTEGER, null, ['nullable' => false, 'primary' => true]);
        $connection->createTable($table);

        $this->assertContains($this->tableName, $this->getListedTables($this->executeCommand()));

        $connection->dropTable($this->tableName);

        $this->assertNotContains($this->tableName, $this->getListedTables($this->executeCommand()));
    }

    private function executeCommand(): CommandTester
    {
        $commandTester = new CommandTester(Bootstrap::getObjectManager()->create(ListDatabaseTables::class));
        $commandTester->execute([]);

        return $commandTester;
    }

    /**
     * @return string[]
     */
    private function getListedTables(CommandTester $commandTester): array
    {
        return explode(PHP_EOL, rtrim($commandTester->getDisplay(), PHP_EOL));
    }

    private function getConnection(): AdapterInterface
    {
        return Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }
}
