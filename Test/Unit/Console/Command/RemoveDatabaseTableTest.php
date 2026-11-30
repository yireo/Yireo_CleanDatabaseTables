<?php
declare(strict_types=1);

namespace Yireo\CleanDatabaseTables\Test\Unit\Console\Command;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ReaderComposite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanDatabaseTables\Console\Command\RemoveDatabaseTable;

class RemoveDatabaseTableTest extends TestCase
{
    private AdapterInterface&MockObject $connection;
    private ResourceConnection&MockObject $resourceConnection;
    private ReaderComposite&MockObject $schemaReader;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('getTables')->willReturn(['foo', 'pre_foo', '<b>foo</b>', 'foo_view']);
        $this->connection->method('fetchCol')->willReturn(['foo_view']);

        $this->resourceConnection = $this->createMock(ResourceConnection::class);
        $this->resourceConnection->method('getConnection')->willReturn($this->connection);
        $this->resourceConnection->method('getTableName')->willReturnArgument(0);

        $this->schemaReader = $this->createMock(ReaderComposite::class);
        $this->schemaReader->method('read')->willReturn(['table' => []]);

        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testConfiguration(): void
    {
        $command = $this->createCommand();
        $definition = $command->getDefinition();

        $this->assertSame('db:table:remove', $command->getName());
        $this->assertNotEmpty($command->getDescription());
        $this->assertTrue($definition->getArgument('table')->isRequired());
        $this->assertSame('f', $definition->getOption('force')->getShortcut());
        $this->assertFalse($definition->getOption('force')->acceptValue());
    }

    #[DataProvider('getMissingTables')]
    public function testFailsWithMissingTable(string $tableName): void
    {
        $this->connection->expects($this->never())->method('dropTable');
        $this->logger->expects($this->never())->method($this->anything());

        $schemaReader = $this->createMock(ReaderComposite::class);
        $schemaReader->expects($this->never())->method('read');
        $this->schemaReader = $schemaReader;

        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => $tableName, '--force' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('does not exist', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getMissingTables(): array
    {
        return [
            'unknown' => ['bar'],
            'other schema' => ['otherdb.foo'],
            'different case' => ['FOO'],
        ];
    }

    public function testEscapesTableNameOfMissingTable(): void
    {
        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => '<error>bar</error>', '--force' => true], ['decorated' => true]);

        $this->assertStringContainsString('<error>bar</error>', $commandTester->getDisplay());
    }

    public function testRefusesViewEvenWithForce(): void
    {
        $this->connection->expects($this->never())->method('dropTable');
        $this->logger->expects($this->never())->method($this->anything());

        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => 'foo_view', '--force' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('is a view', $commandTester->getDisplay());
    }

    public function testRefusesPrefixedDeclaredTableWithoutForce(): void
    {
        $this->setTablePrefix('pre_');
        $this->schemaReader = $this->createSchemaReader(['table' => ['foo' => []]]);
        $this->connection->expects($this->never())->method('dropTable');

        $commandTester = $this->createCommandTester();
        $commandTester->setInputs(['y']);
        $commandTester->execute(['table' => 'pre_foo']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('declared by an enabled module', $commandTester->getDisplay());
    }

    public function testUnprefixedTableIsNotDeclaredWithPrefix(): void
    {
        $this->setTablePrefix('pre_');
        $this->schemaReader = $this->createSchemaReader(['table' => ['foo' => []]]);
        $this->connection->expects($this->never())->method('dropTable');

        $commandTester = $this->createCommandTester();
        $commandTester->setInputs(['n']);
        $commandTester->execute(['table' => 'foo']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Aborted', $commandTester->getDisplay());
        $this->assertStringNotContainsString('declared by an enabled module', $commandTester->getDisplay());
    }

    /**
     * @param array<mixed> $schema
     */
    #[DataProvider('getSchemasWithoutTables')]
    public function testSchemaWithoutTableListIsNotDeclared(array $schema): void
    {
        $this->schemaReader = $this->createSchemaReader($schema);
        $this->connection->expects($this->once())->method('dropTable')->with('foo');

        $commandTester = $this->createCommandTester();
        $commandTester->setInputs(['y']);
        $commandTester->execute(['table' => 'foo']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function getSchemasWithoutTables(): array
    {
        return [
            'empty' => [[]],
            'no array' => [['table' => 'foo']],
        ];
    }

    public function testForceSkipsSchemaAndConfirmation(): void
    {
        $schemaReader = $this->createMock(ReaderComposite::class);
        $schemaReader->expects($this->never())->method('read');
        $this->schemaReader = $schemaReader;

        $this->connection->expects($this->once())->method('dropTable')->with('foo');
        $this->logger->expects($this->exactly(2))->method('notice')
            ->with($this->anything(), $this->callback(fn (array $context) => $context['force'] === true));

        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => 'foo', '-f' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringNotContainsString('[y/N]', $commandTester->getDisplay());
    }

    public function testFailsWithoutForceInNonInteractiveMode(): void
    {
        $this->connection->expects($this->never())->method('dropTable');

        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => 'foo'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('without confirmation', $commandTester->getDisplay());
    }

    #[DataProvider('getDeclinedAnswers')]
    public function testAbortsWhenNotConfirmed(string $answer): void
    {
        $this->connection->expects($this->never())->method('dropTable');
        $this->logger->expects($this->never())->method('notice');

        $commandTester = $this->createCommandTester();
        $commandTester->setInputs([$answer]);
        $commandTester->execute(['table' => 'foo']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Aborted', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getDeclinedAnswers(): array
    {
        return [
            'no' => ['n'],
            'default' => [''],
        ];
    }

    public function testDropsTableWhenConfirmed(): void
    {
        $this->connection->expects($this->once())->method('dropTable')->with('<b>foo</b>');

        $expectedContext = ['table' => '<b>foo</b>', 'user' => $this->getProcessUser(), 'force' => false];
        $messages = [];
        $this->logger->expects($this->exactly(2))->method('notice')
            ->willReturnCallback(function (string $message, array $context) use (&$messages, $expectedContext) {
                $this->assertSame($expectedContext, $context);
                $messages[] = $message;
            });

        $commandTester = $this->createCommandTester();
        $commandTester->setInputs(['y']);
        $commandTester->execute(['table' => '<b>foo</b>'], ['decorated' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Dropped table "<b>foo</b>"', $commandTester->getDisplay());
        $this->assertSame([
            'Dropping database table via db:table:remove',
            'Dropped database table via db:table:remove',
        ], $messages);
    }

    public function testFailsCleanlyWhenDropFails(): void
    {
        $this->connection->method('dropTable')->willThrowException(new RuntimeException('Cannot drop <foo>'));
        $this->logger->expects($this->once())->method('notice')->with('Dropping database table via db:table:remove');
        $this->logger->expects($this->once())->method('error')
            ->with(
                'Failed to drop database table via db:table:remove',
                $this->callback(fn (array $context) => $context['table'] === 'foo'
                    && $context['exception'] === 'Cannot drop <foo>')
            );

        $commandTester = $this->createCommandTester();
        $commandTester->execute(['table' => 'foo', '--force' => true], ['decorated' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Failed to drop table "foo": Cannot drop <foo>', $commandTester->getDisplay());
        $this->assertStringNotContainsString('Dropped table', $commandTester->getDisplay());
    }

    private function getProcessUser(): string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $userInfo = posix_getpwuid(posix_geteuid());
            if (is_array($userInfo) && !empty($userInfo['name'])) {
                return (string)$userInfo['name'];
            }
        }

        return get_current_user();
    }

    private function setTablePrefix(string $prefix): void
    {
        $this->resourceConnection = $this->createMock(ResourceConnection::class);
        $this->resourceConnection->method('getConnection')->willReturn($this->connection);
        $this->resourceConnection->method('getTableName')
            ->willReturnCallback(fn (string $tableName) => $prefix . $tableName);
    }

    /**
     * @param array<mixed> $schema
     */
    private function createSchemaReader(array $schema): ReaderComposite&MockObject
    {
        $schemaReader = $this->createMock(ReaderComposite::class);
        $schemaReader->method('read')->with('all')->willReturn($schema);

        return $schemaReader;
    }

    private function createCommand(): RemoveDatabaseTable
    {
        return new RemoveDatabaseTable($this->resourceConnection, $this->schemaReader, $this->logger);
    }

    private function createCommandTester(): CommandTester
    {
        $command = $this->createCommand();
        $application = new Application();
        $application->add($command);

        return new CommandTester($command);
    }
}
