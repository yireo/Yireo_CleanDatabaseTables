<?php
declare(strict_types=1);

namespace Yireo\CleanDatabaseTables\Test\Unit\Console\Command;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanDatabaseTables\Console\Command\ListDatabaseTables;

class ListDatabaseTablesTest extends TestCase
{
    public function testConfiguration(): void
    {
        $command = new ListDatabaseTables($this->createResourceConnection([]));

        $this->assertSame('db:table:list', $command->getName());
        $this->assertNotEmpty($command->getDescription());
    }

    public function testListsEveryTableOnItsOwnLine(): void
    {
        $commandTester = new CommandTester(new ListDatabaseTables($this->createResourceConnection(['foo', 'bar'])));
        $commandTester->execute([]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('foo' . PHP_EOL . 'bar' . PHP_EOL, $commandTester->getDisplay());
    }

    public function testEscapesTableNames(): void
    {
        $commandTester = new CommandTester(new ListDatabaseTables($this->createResourceConnection(['<info>foo</info>'])));
        $commandTester->execute([], ['decorated' => true]);

        $this->assertSame('<info>foo</info>' . PHP_EOL, $commandTester->getDisplay());
    }

    public function testSucceedsWithoutTables(): void
    {
        $commandTester = new CommandTester(new ListDatabaseTables($this->createResourceConnection([])));
        $commandTester->execute([]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('', $commandTester->getDisplay());
    }

    /**
     * @param string[] $tables
     */
    private function createResourceConnection(array $tables): ResourceConnection
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('getTables')->willReturn($tables);

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);

        return $resourceConnection;
    }
}
