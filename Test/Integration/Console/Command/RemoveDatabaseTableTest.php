<?php
declare(strict_types=1);

namespace Yireo\CleanDatabaseTables\Test\Integration\Console\Command;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ReaderComposite;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanDatabaseTables\Console\Command\RemoveDatabaseTable;
use Yireo\CleanDatabaseTables\Test\Integration\Stub\InMemoryLogger;

#[DbIsolation(false)]
class RemoveDatabaseTableTest extends TestCase
{
    private const TEMPORARY_TABLE = 'yireo_cleandatabasetables_test';
    private const TEMPORARY_VIEW = 'yireo_cleandatabasetables_test_view';
    private const TEMPORARY_CHILD_TABLE = 'yireo_cleandatabasetables_test_child';

    private string $tableName;
    private string $viewName;
    private string $childTableName;

    protected function setUp(): void
    {
        $resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $this->tableName = $resourceConnection->getTableName(self::TEMPORARY_TABLE);
        $this->viewName = $resourceConnection->getTableName(self::TEMPORARY_VIEW);
        $this->childTableName = $resourceConnection->getTableName(self::TEMPORARY_CHILD_TABLE);

        $this->cleanup();
        $connection = $this->getConnection();
        $table = $connection->newTable($this->tableName)
            ->addColumn('id', Table::TYPE_INTEGER, null, ['nullable' => false, 'primary' => true]);
        $connection->createTable($table);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
    }

    public function testFailsWithMissingTable(): void
    {
        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => 'yireo_missing_table', '--force' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('does not exist', $commandTester->getDisplay());
    }

    public function testEscapesNameOfMissingTable(): void
    {
        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => '<error>yireo_missing</error>', '--force' => true], ['decorated' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('<error>yireo_missing</error>', $commandTester->getDisplay());
    }

    public function testFailsWithTableInOtherSchema(): void
    {
        $schema = (string)$this->getConnection()->fetchOne('SELECT DATABASE()');
        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => $schema . '.' . $this->tableName, '--force' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertTrue($this->getConnection()->isTableExists($this->tableName));
    }

    public function testFailsWithDeclaredTableWithoutForce(): void
    {
        $resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $tableName = $resourceConnection->getTableName('core_config_data');

        $commandTester = $this->createCommandTester();
        $commandTester->setInputs(['y']);
        $commandTester->execute(['table' => $tableName]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('declared by an enabled module', $commandTester->getDisplay());
        $this->assertTrue($this->getConnection()->isTableExists($tableName));
    }

    public function testRefusesStubbedDeclaredTableWithoutForce(): void
    {
        $commandTester = $this->createCommandTester(null, [self::TEMPORARY_TABLE]);
        $commandTester->setInputs(['y']);
        $commandTester->execute(['table' => $this->tableName]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('declared by an enabled module', $commandTester->getDisplay());
        $this->assertTrue($this->getConnection()->isTableExists($this->tableName));
    }

    public function testDropsStubbedDeclaredTableWithForce(): void
    {
        $commandTester = $this->createCommandTester(null, [self::TEMPORARY_TABLE]);
        $commandTester->execute(['table' => $this->tableName, '--force' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertFalse($this->getConnection()->isTableExists($this->tableName));
    }

    public function testFailsWithoutForceInNonInteractiveMode(): void
    {
        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => $this->tableName], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('without confirmation', $commandTester->getDisplay());
        $this->assertTrue($this->getConnection()->isTableExists($this->tableName));
    }

    public function testAbortsWhenNotConfirmed(): void
    {
        $commandTester = $this->createCommandTester();
        $commandTester->setInputs(['n']);
        $commandTester->execute(['table' => $this->tableName]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertTrue($this->getConnection()->isTableExists($this->tableName));
    }

    public function testDropsTableWhenConfirmed(): void
    {
        $logger = $this->createLogger();
        $commandTester = $this->createCommandTester($logger);
        $commandTester->setInputs(['y']);
        $commandTester->execute(['table' => $this->tableName]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Dropped table', $commandTester->getDisplay());
        $this->assertFalse($this->getConnection()->isTableExists($this->tableName));

        $this->assertSame(['notice', 'notice'], array_column($logger->records, 'level'));
        foreach ($logger->records as $record) {
            $this->assertSame($this->tableName, $record['context']['table']);
            $this->assertFalse($record['context']['force']);
            $this->assertNotEmpty($record['context']['user']);
        }
    }

    public function testDropsTableWithForce(): void
    {
        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => $this->tableName, '--force' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertFalse($this->getConnection()->isTableExists($this->tableName));
    }

    public function testDropsTableWithForceShortcut(): void
    {
        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => $this->tableName, '-f' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertFalse($this->getConnection()->isTableExists($this->tableName));
    }

    public function testRefusesView(): void
    {
        $connection = $this->getConnection();
        $this->executeDdl(sprintf(
            'CREATE VIEW %s AS SELECT * FROM %s',
            $connection->quoteIdentifier($this->viewName),
            $connection->quoteIdentifier($this->tableName)
        ));

        $logger = $this->createLogger();
        $commandTester = $this->createCommandTester($logger);
        $commandTester->execute(['table' => $this->viewName, '--force' => true], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('is a view', $commandTester->getDisplay());
        $this->assertContains($this->viewName, $connection->getTables());
        $this->assertSame([], $logger->records);
    }

    public function testFailsCleanlyWithForeignKeyReference(): void
    {
        $connection = $this->getConnection();
        $childTable = $connection->newTable($this->childTableName)
            ->addColumn('id', Table::TYPE_INTEGER, null, ['nullable' => false, 'primary' => true])
            ->addColumn('parent_id', Table::TYPE_INTEGER, null, ['nullable' => false])
            ->addForeignKey(
                $connection->getForeignKeyName($this->childTableName, 'parent_id', $this->tableName, 'id'),
                'parent_id',
                $this->tableName,
                'id'
            );
        $connection->createTable($childTable);

        $logger = $this->createLogger();
        $commandTester = $this->createCommandTester($logger);
        $commandTester->execute(['table' => $this->tableName, '--force' => true], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Failed to drop table', $commandTester->getDisplay());
        $this->assertTrue($connection->isTableExists($this->tableName));
        $this->assertTrue($connection->isTableExists($this->childTableName));
        $this->assertSame(['notice', 'error'], array_column($logger->records, 'level'));
    }

    /**
     * @param string[]|null $declaredTables
     */
    private function createCommandTester(?LoggerInterface $logger = null, ?array $declaredTables = null): CommandTester
    {
        $arguments = [];
        if ($logger !== null) {
            $arguments['logger'] = $logger;
        }

        if ($declaredTables !== null) {
            $schemaReader = $this->createMock(ReaderComposite::class);
            $schemaReader->method('read')->willReturn(['table' => array_fill_keys($declaredTables, [])]);
            $arguments['schemaReader'] = $schemaReader;
        }

        $command = Bootstrap::getObjectManager()->create(RemoveDatabaseTable::class, $arguments);
        $application = new Application();
        $application->add($command);

        return new CommandTester($command);
    }

    private function createLogger(): InMemoryLogger
    {
        return new InMemoryLogger();
    }

    private function cleanup(): void
    {
        $connection = $this->getConnection();
        $this->executeDdl('DROP VIEW IF EXISTS ' . $connection->quoteIdentifier($this->viewName));
        $connection->dropTable($this->childTableName);
        $connection->dropTable($this->tableName);
    }

    private function executeDdl(string $sql): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $config = (array)$objectManager->get(DeploymentConfig::class)->get('db/connection/default');
        $ddlConnection = $objectManager->get(ConnectionFactory::class)->create($config);
        $ddlConnection->query($sql);
        $ddlConnection->closeConnection();
    }

    private function getConnection(): AdapterInterface
    {
        return Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }
}
