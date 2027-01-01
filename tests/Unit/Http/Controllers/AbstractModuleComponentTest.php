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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Controllers;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Http\Controllers\AbstractModuleComponent;
use Fisharebest\Webtrees\Http\Controllers\ModulesAll;
use Fisharebest\Webtrees\Http\Controllers\ModulesMenus;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleInterface;
use Fisharebest\Webtrees\Module\ModuleMenuInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function array_fill_keys;
use function array_reverse;
use function preg_match_all;
use function route;

#[CoversClass(AbstractModuleComponent::class)]
#[CoversClass(ModulesAll::class)]
#[CoversClass(ModulesMenus::class)]
class AbstractModuleComponentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testAllModulesCanBeUnchecked(): void
    {
        $html = (string) Registry::container()->get(ModulesAll::class)->get()->getBody();
        preg_match_all('/name="modules\[\]" value="([^"]+)"/', $html, $matches);
        self::assertContains('charts', $matches[1]);

        $request = self::createRequest('POST', params: ['modules' => $matches[1]])
            ->withAttribute('route', new Route('/', ModulesAll::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame(route(ModulesAll::class), $response->getHeaderLine('Location'));
        self::assertSame(0, DB::query(table: 'module')->whereEqual('status', 'enabled')->count());
    }

    public function testIncompleteSubmissionDoesNotDisableModules(): void
    {
        $controller = Registry::container()->get(ModulesAll::class);
        $this->expectException(HttpBadRequestException::class);
        try {
            $controller->post(['charts']);
        } finally {
            self::assertSame('enabled', DB::query(table: 'module')->whereEqual('module_name', 'charts')->value('status'));
        }
    }

    public function testInsertsAndUpdatesModuleAccess(): void
    {
        $tree       = Registry::container()->get(TreeService::class)->create('test', 'Test');
        $controller = Registry::container()->get(ModulesMenus::class);
        $modules    = (new ModuleService())->findByInterface(ModuleMenuInterface::class, true)
            ->map(static fn (ModuleInterface $module): string => $module->name())->values()->array();
        $modules = array_reverse($modules);
        $access  = array_fill_keys($modules, [$tree->id() => (string) AccessLevel::Member->value]);
        $html    = (string) $controller->get()->getBody();
        self::assertStringContainsString('name="access[charts-menu][' . $tree->id() . ']"', $html);
        self::assertStringContainsString('name="enabled[]" value="charts-menu"', $html);

        $response = $controller->post($modules, ['charts-menu'], $access);
        self::assertSame(route(ModulesMenus::class), $response->getHeaderLine('Location'));
        self::assertSame($modules, DB::query(table: 'module')->whereIn('module_name', $modules)->orderBy(DB::ascending('menu_order'))->pluck('module_name'));
        self::assertSame(['charts-menu'], DB::query(table: 'module')->whereIn('module_name', $modules)->whereEqual('status', 'enabled')->pluck('module_name'));

        $privacy = DB::query(table: 'module_privacy')
            ->whereEqual('module_name', 'charts-menu')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('interface', ModuleMenuInterface::class);
        self::assertSame(AccessLevel::Member->value, (int) $privacy->value('access_level'));

        $access['charts-menu'][$tree->id()] = (string) AccessLevel::Manager->value;
        $controller->post($modules, ['charts-menu'], $access);
        self::assertSame(1, $privacy->count());
        self::assertSame(AccessLevel::Manager->value, (int) $privacy->value('access_level'));
    }

    #[TestWith(['invalid'])]
    #[TestWith(['3'])]
    #[TestWith([''])]
    public function testInvalidAccessDoesNotChangeSettings(string $value): void
    {
        $tree    = Registry::container()->get(TreeService::class)->create('test', 'Test');
        $modules = (new ModuleService())->findByInterface(ModuleMenuInterface::class, true)
            ->map(static fn (ModuleInterface $module): string => $module->name())->values()->array();
        $access = array_fill_keys($modules, [$tree->id() => '1']);
        $access['charts-menu'][$tree->id()] = $value;

        $this->expectException(HttpBadRequestException::class);
        try {
            Registry::container()->get(ModulesMenus::class)->post($modules, [], $access);
        } finally {
            self::assertSame(0, DB::query(table: 'module_privacy')->count());
            self::assertSame('enabled', DB::query(table: 'module')->whereEqual('module_name', 'charts-menu')->value('status'));
        }
    }
}
