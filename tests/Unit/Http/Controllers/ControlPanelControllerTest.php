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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\ControlPanel;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\AdminService;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\HousekeepingService;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\PhpService;
use Fisharebest\Webtrees\Services\ServerCheckService;
use Fisharebest\Webtrees\Services\TimeoutService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UpgradeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

use function substr_count;

#[CoversClass(ControlPanel::class)]
class ControlPanelControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testControlPanel(): void
    {
        $admin_service         = new AdminService();
        $message_service       = new MessageService(email_service: new EmailService(), user_service: new UserService(new SystemClock()));
        $module_service        = new ModuleService();
        $module_service->bootModules(new WebtreesTheme());
        $housekeeping_service  = new HousekeepingService(new SystemClock());
        $server_check_service  = new ServerCheckService(php_service: new PhpService());
        $timeout_service       = new TimeoutService(php_service: new PhpService(), clock: new SystemClock());
        $gedcom_import_service = new GedcomImportService();
        $tree_service          = new TreeService($gedcom_import_service);
        $tree_service->create('statistics-totals', 'Statistics totals test tree');
        $private_tree = $tree_service->create('private', 'Members only tree');
        DB::query(table: 'gedcom')->whereEqual('gedcom_id', $private_tree->id())->update(['private' => 1]);

        $upgrade_service       = new UpgradeService(
            self::createStub(ClientInterface::class),
            self::createStub(RequestFactoryInterface::class),
            $timeout_service,
            new SystemClock(),
        );
        $user_service          = new UserService(new SystemClock());
        $user = $user_service->create('admin', 'Administrator', 'admin@example.com', 'password');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $custom = self::createMock(ModuleCustomInterface::class);
        $custom->method('title')->willReturn('Custom example');
        $custom->method('isEnabled')->willReturn(false);
        $custom->method('customModuleVersion')->willReturn('1.2.3');
        $custom->method('customModuleAuthorName')->willReturn('Example author');
        $custom->method('customModuleSupportUrl')->willReturn('https://example.org/support');
        $custom->expects(self::never())->method('customModuleLatestVersion');
        $modules = $module_service->all(true)->merge(['example' => $custom]);
        Registry::cache()->array()->forget('all-modules');
        Registry::cache()->array()->remember('all-modules', static fn () => $modules);

        $controller            = new ControlPanel(
            $admin_service,
            $housekeeping_service,
            message_service: $message_service,
            module_service: $module_service,
            server_check_service: $server_check_service,
            tree_service: $tree_service,
            upgrade_service: $upgrade_service,
            user_service: $user_service,
            clock: new SystemClock(),
        );
        $request               = self::createRequest();
        $response              = $controller->get();

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertSame(1, substr_count($html, 'Example author'));
        self::assertMatchesRegularExpression('~Custom modules.*Custom example.*Disabled.*1\.2\.3.*Example author.*href="https://example.org/support"~s', $html);
        self::assertMatchesRegularExpression('~Statistics totals test tree[^<]*</a>\s*</th>\s*<td[^>]*>\s*<span class="visually-hidden">Show to visitors</span>~', $html);
        self::assertMatchesRegularExpression('~Members only tree[^<]*</a>\s*</th>\s*<td[^>]*>\s*<span title="Show to members">\s*<span class="wt-icon-lock"~', $html);
    }
}
