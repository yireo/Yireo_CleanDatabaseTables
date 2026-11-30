<?php
declare(strict_types=1);

namespace Yireo\CleanDatabaseTables\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\CleanDatabaseTables\Console\Command\ListDatabaseTables;
use Yireo\CleanDatabaseTables\Console\Command\RemoveDatabaseTable;

final class CommandListTest extends TestCase
{
    /**
     * @param class-string<Command> $className
     */
    #[DataProvider('commandProvider')]
    public function testCommandIsRegistered(string $itemName, string $className, string $commandName): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();
        $command = $commands[$itemName] ?? null;

        $this->assertInstanceOf($className, $command);
        $this->assertSame($commandName, $command->getName());
    }

    /**
     * @return array<string, array{string, class-string<Command>, string}>
     */
    public static function commandProvider(): array
    {
        return [
            'list' => ['yireo_cleandatabasetables_list_database_tables', ListDatabaseTables::class, 'db:table:list'],
            'remove' => [
                'yireo_cleandatabasetables_remove_database_table',
                RemoveDatabaseTable::class,
                'db:table:remove',
            ],
        ];
    }
}
