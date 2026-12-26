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
use Fisharebest\Webtrees\Http\Controllers\FamilyPage;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ClipboardService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function substr_count;

#[CoversClass(FamilyPage::class)]
class FamilyPageTest extends TestCase
{
    public function testChildCountWarnsOnlyForDifferentReportedCounts(): void
    {
        self::createDatabase();
        (new ModuleService())->bootModules(new WebtreesTheme());
        $user = (new UserService(new SystemClock()))->create('admin', 'Admin', 'admin@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('test', 'Test');
        $import->importRecord("0 @F1@ FAM\n1 NCHI 0\n1 NCHI 1\n1 NCHI 6", $tree, true);
        $family = Registry::familyFactory()->make('F1', $tree);
        self::assertNotNull($family);

        $request = self::createRequest(attributes: ['tree' => $tree, 'xref' => 'F1', 'slug' => Registry::slugFactory()->make($family)]);
        $html    = (string) (new FamilyPage($user, new ClipboardService()))->get($request, $tree)->getBody();

        self::assertStringContainsString('No children', $html);
        self::assertStringContainsString('title="1 child"', $html);
        self::assertStringContainsString('title="6 children"', $html);
        self::assertStringNotContainsString('Re-order children', $html);
    }

    public function testClass(): void
    {
        self::assertTrue(class_exists(FamilyPage::class));
    }
}
