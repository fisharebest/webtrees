<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleAnalyticsInterface;
use Fisharebest\Webtrees\Module\ModuleBlockInterface;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleDataFixInterface;
use Fisharebest\Webtrees\Module\ModuleInterface;
use Fisharebest\Webtrees\Module\ModuleMenuInterface;
use Fisharebest\Webtrees\Module\ModuleReportInterface;
use Fisharebest\Webtrees\Module\ModuleSidebarInterface;
use Fisharebest\Webtrees\Module\ModuleTabInterface;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\Composer\VendorModuleService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Webtrees;
use PHPUnit\Framework\Attributes\CoversClass;

use function bin2hex;
use function file_put_contents;
use function mkdir;
use function random_bytes;
use function rmdir;
use function unlink;

#[CoversClass(ModuleService::class)]
class ModuleServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testAll(): void
    {
        $module_service = new ModuleService();

        self::assertNotEmpty($module_service->all()->array());
    }

    public function testAllIncludesVendorModules(): void
    {
        $module = self::createStub(ModuleCustomInterface::class);
        $module->method('name')->willReturn('_vendor-module_');

        $vendor_module_service = self::createStub(VendorModuleService::class);
        $vendor_module_service->method('getVendorModules')->willReturn(new Collection(['_vendor-module_' => $module]));

        $module_service = new ModuleService($vendor_module_service);

        self::assertSame($module, $module_service->all(true)->get('_vendor-module_'));
    }

    public function testAppliesThePersistedStatusToVendorModules(): void
    {
        DB::query(table: 'module')->insert(values: [
            'module_name' => '_vendor-module_',
            'status' => 'disabled',
        ]);
        Registry::cache()->array()->forget('all-modules');

        $module = new class () extends AbstractModule implements ModuleCustomInterface {
            use ModuleCustomTrait;
        };
        $module->setName('_vendor-module_');

        $vendor_module_service = self::createStub(VendorModuleService::class);
        $vendor_module_service->method('getVendorModules')->willReturn(new Collection(['_vendor-module_' => $module]));

        $module_service = new ModuleService($vendor_module_service);

        self::assertFalse($module_service->all(true)->get('_vendor-module_')->isEnabled());
    }

    public function testCustomModuleNamesAreReservedForVendorModules(): void
    {
        $module_name = 'test-' . bin2hex(random_bytes(8));
        $directory   = Webtrees::MODULES_DIR . $module_name;

        $vendor_module_service = $this->createMock(VendorModuleService::class);
        $vendor_module_service
            ->expects($this->once())
            ->method('getVendorModules')
            ->with(self::containsIdentical($module_name))
            ->willReturn(new Collection([]));

        mkdir($directory);

        try {
            file_put_contents($directory . '/module.php', '<?php return null;');

            (new ModuleService($vendor_module_service))->all(true);
        } finally {
            unlink($directory . '/module.php');
            rmdir($directory);
        }
    }

    public function testIgnoresACustomModuleWithAnUnsupportedName(): void
    {
        $module_name = 'test.' . bin2hex(random_bytes(8));
        $directory   = Webtrees::MODULES_DIR . $module_name;

        mkdir($directory);

        try {
            file_put_contents($directory . '/module.php', '<?php throw new RuntimeException("included");');

            (new ModuleService())->all(true);
        } finally {
            unlink($directory . '/module.php');
            rmdir($directory);
        }

        self::assertSame([], FlashMessages::getMessages());
    }

    public function testAllAppliesPersistedModuleStatus(): void
    {
        DB::query(table: 'module')->insert(values: [
            'module_name' => 'charts',
            'status' => 'disabled',
        ]);
        Registry::cache()->array()->forget('all-modules');

        $module_service = new ModuleService();

        self::assertFalse($module_service->all(true)->get('charts')->isEnabled());
    }

    public function testFindByComponent(): void
    {
        $user_service   = new UserService(new \Fisharebest\Webtrees\Clock\SystemClock());
        $module_service = new ModuleService();

        $tree = $this->importTree('demo.ged');
        $user = $user_service->create('UserName', 'RealName', 'user@example.com', 'secret');

        self::assertNotEmpty($module_service->findByComponent(ModuleBlockInterface::class, $tree, $user)->array());
        self::assertNotEmpty($module_service->findByComponent(ModuleChartInterface::class, $tree, $user)->array());
        self::assertNotEmpty($module_service->findByComponent(ModuleMenuInterface::class, $tree, $user)->array());
        self::assertNotEmpty($module_service->findByComponent(ModuleReportInterface::class, $tree, $user)->array());
        self::assertNotEmpty($module_service->findByComponent(ModuleSidebarInterface::class, $tree, $user)->array());
        self::assertNotEmpty($module_service->findByComponent(ModuleTabInterface::class, $tree, $user)->array());
    }

    public function testFindByInterface(): void
    {
        $module_service = new ModuleService();

        self::assertNotEmpty($module_service->findByInterface(ModuleAnalyticsInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleBlockInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleChartInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleConfigInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleDataFixInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleMenuInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleReportInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleSidebarInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleTabInterface::class, true)->array());
        self::assertNotEmpty($module_service->findByInterface(ModuleThemeInterface::class, true)->array());
    }

    public function testOtherModules(): void
    {
        DB::query(table: 'module')->insert(values: ['module_name' => 'not-a-module']);

        $module_service = new ModuleService();

        // Ignore any custom modules that happen to be installed in the development environment.
        $modules = $module_service->otherModules()
            ->filter(fn (ModuleInterface $module): bool => !$module instanceof ModuleCustomInterface);

        self::assertCount(3, $modules);
    }

    public function testDeletedModules(): void
    {
        DB::query(table: 'module')->insert(values: ['module_name' => 'not-a-module']);

        $module_service = new ModuleService();

        $deleted_modules = $module_service->deletedModules();

        self::assertCount(1, $deleted_modules);
        self::assertSame('not-a-module', $deleted_modules->first());
    }
}
