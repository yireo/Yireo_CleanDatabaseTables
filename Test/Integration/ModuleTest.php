<?php
declare(strict_types=1);

namespace Yireo\CleanDatabaseTables\Test\Integration;

use PHPUnit\Framework\TestCase;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsEnabled;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegistered;

final class ModuleTest extends TestCase
{
    use AssertModuleIsEnabled;
    use AssertModuleIsRegistered;

    public function testIfModuleIsEnabled(): void
    {
        $this->assertModuleIsRegistered('Yireo_CleanDatabaseTables');
        $this->assertModuleIsEnabled('Yireo_CleanDatabaseTables');
    }
}
