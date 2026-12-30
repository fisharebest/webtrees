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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\FamilyNavigatorModule;
use Fisharebest\Webtrees\Module\RelativesTabModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function strip_tags;

#[CoversClass(FamilyNavigatorModule::class)]
#[CoversClass(RelativesTabModule::class)]
class RelativesTabModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(RelativesTabModule::class));
    }

    public function testRelationshipsFollowTheDisplayedFamily(): void
    {
        self::createDatabase();
        $user = (new UserService(new SystemClock()))->create('admin', 'Admin', 'admin@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('families', 'Families');
        self::createRequest(attributes: ['tree' => $tree]);
        $modules = self::createStub(ModuleService::class);
        $modules->method('findByComponent')->willReturn(new Collection());
        Registry::container()->set(ModuleService::class, $modules);

        $records = [
            "0 @I1@ INDI\n1 SEX F\n1 BIRT\n2 DATE 2000\n1 FAMC @F1@\n2 PEDI foster\n1 FAMC @F2@",
            "0 @I2@ INDI\n1 SEX F\n1 BIRT\n2 DATE 1970\n1 FAMC @F1@\n1 FAMS @F2@\n1 FAMS @F3@",
            "0 @I3@ INDI\n1 SEX M\n1 FAMS @F3@",
            "0 @I4@ INDI\n1 SEX M\n1 FAMC @F3@",
            "0 @F1@ FAM\n1 CHIL @I2@\n1 CHIL @I1@",
            "0 @F2@ FAM\n1 WIFE @I2@\n1 CHIL @I1@",
            "0 @F3@ FAM\n1 HUSB @I3@\n1 WIFE @I2@\n1 MARR Y\n1 CHIL @I4@",
        ];

        foreach ($records as $record) {
            $import->importRecord($record, $tree, true);
        }

        $daughter   = Registry::individualFactory()->make('I1', $tree);
        $mother     = Registry::individualFactory()->make('I2', $tree);
        $stepfather = Registry::individualFactory()->make('I3', $tree);
        self::assertInstanceOf(Individual::class, $daughter);
        self::assertInstanceOf(Individual::class, $mother);
        self::assertInstanceOf(Individual::class, $stepfather);

        $tab          = new RelativesTabModule();
        $sidebar      = new FamilyNavigatorModule();
        $daughter_tab = $tab->getTabContent($daughter);
        self::assertStringContainsString('Add a father', $daughter_tab);
        self::assertStringContainsString('Add a mother', $daughter_tab);
        self::assertMatchesRegularExpression('~Create a new family\s+Add a husband\s+Add a husband using an existing individual\s+Add a child\s+Link this individual to an existing family as a child, or change their pedigree~', strip_tags($daughter_tab));
        self::assertMatchesRegularExpression('~class="wt-date-difference[^"]*">.*?</div>\s*<div class="wt-relationship-label">\s*herself~s', $daughter_tab);

        $navigator = $sidebar->getSidebarContent($daughter);
        self::assertMatchesRegularExpression('~class="dropdown wt-relationship-label">\s*<a [^>]+>\s*elder sister~', $navigator);
        self::assertMatchesRegularExpression('~class="wt-relationship-label">\s*half-brother~', $navigator);

        foreach ([$daughter_tab, $navigator] as $html) {
            $labels = strip_tags($html);
            self::assertMatchesRegularExpression('/Family with foster parents.*Family with parents.*Mother’s family with /s', $labels);
            self::assertMatchesRegularExpression('/\belder sister\b.*\bmother\b.*\bstepfather\b.*\bmother\b.*\bhalf-brother\b/s', $labels);
            self::assertStringContainsString('herself', $labels);
        }

        self::assertStringNotContainsString('Re-order families', $tab->getTabContent($mother));

        $stepfather_tab = $tab->getTabContent($stepfather);
        self::assertStringContainsString('Add a husband', $stepfather_tab);
        self::assertStringContainsString('stepdaughter', $stepfather_tab);
        self::assertStringContainsString('stepdaughter', $sidebar->getSidebarContent($stepfather));
        self::assertMatchesRegularExpression('~Create a new family\s+Add a father\s+Add a mother\s+Add a wife\s~', strip_tags($stepfather_tab));
    }
}
