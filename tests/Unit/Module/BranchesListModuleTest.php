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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\BranchesListModule;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionMethod;

use function array_map;
use function e;
use function route;
use function strip_tags;
use function substr_count;

#[CoversClass(BranchesListModule::class)]
class BranchesListModuleTest extends TestCase
{
    public function testBranchFormReplacesSurnameAndClearsUncheckedFilters(): void
    {
        self::createDatabase();
        (new ModuleService())->bootModules(new WebtreesTheme());
        $tree = Registry::container()->get(TreeService::class)->create('first', 'First');
        $user = Registry::container()->get(UserService::class)->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $module = Registry::container()->get(BranchesListModule::class);
        self::createRequest(query: ['soundex_std' => '1'], attributes: ['tree' => $tree, 'surname' => 'Smith']);
        $html = (string) $module->get($tree, $user, 'Smith', true)->getBody();
        self::assertStringContainsString('action="' . e(route(BranchesListModule::class, ['tree' => $tree])) . '"', $html);
        self::assertStringContainsString('name="new_surname"', $html);

        $request = self::createRequest('POST', params: ['new_surname' => 'Jones', 'soundex_dm' => '1'], attributes: ['tree' => $tree, 'surname' => 'Smith'])
            ->withAttribute('route', new Route('/', BranchesListModule::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame($module->listUrl($tree, ['soundex_dm' => true, 'soundex_std' => false, 'surname' => 'Jones']), $response->getHeaderLine('Location'));
    }

    public function testBranchNamesPreferExactMatchesThenTheSearchScript(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree = (new TreeService($import))->create('branches', 'Branches');
        $import->importRecord("0 @I1@ INDI\n1 NAME David /Levi/\n1 NAME דוד /לבי/\n1 NAME דוד /לוי/\n1 DEAT Y\n1 FAMS @F1@\n1 FAMS @F2@", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Sarah /Cohen/\n1 NAME שרה /כהן/\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @I3@ INDI\n1 NAME Jane /Smith/\n1 DEAT Y\n1 FAMS @F2@", $tree, true);
        $import->importRecord("0 @I4@ INDI\n1 NAME Sam /Levi/\n1 DEAT Y\n1 FAMC @F1@", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 CHIL @I4@", $tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I1@\n1 WIFE @I3@", $tree, true);

        $individual = Registry::individualFactory()->make('I1', $tree);
        $module = new BranchesListModule(new ModuleService());
        $method = new ReflectionMethod($module, 'getDescendantsHtml');
        $exact = $method->invoke($module, $tree, [], [], 'לוי', true, false, $individual);
        self::assertIsString($exact);
        self::assertSame(1, substr_count($exact, '<details open>'));
        self::assertStringContainsString('</summary><ol><li>', $exact);
        self::assertStringNotContainsString('<ol></ol>', $exact);
        $exact = strip_tags($exact);
        self::assertSame(2, substr_count($exact, 'דוד לוי'));
        self::assertStringContainsString('שרה כהן', $exact);
        self::assertStringContainsString('Jane Smith', $exact);

        $phonetic = $method->invoke($module, $tree, [], [], 'ליווי', true, false, $individual);
        self::assertIsString($phonetic);
        self::assertSame(2, substr_count(strip_tags($phonetic), 'דוד לבי'));
    }

    public function testLoadsDistinctMatchingSurnamesAndSoundexMatches(): void
    {
        self::createDatabase();

        $user = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);

        $tree  = (new TreeService(new GedcomImportService()))->create('name', 'title');
        $smith = $tree->createIndividual("0 @@ INDI\n1 NAME Alice /Smith/\n1 NAME Alice /Smith/");
        $smyth = $tree->createIndividual("0 @@ INDI\n1 NAME Bob /Smyth/");
        $tree->createIndividual("0 @@ INDI\n1 NAME Carol /Jones/");

        $module = new BranchesListModule(new ModuleService());
        $method = new ReflectionMethod($module, 'loadIndividuals');

        $exact = $method->invoke($module, $tree, 'Smith', false, false);
        self::assertIsArray($exact);
        self::assertSame([$smith->xref()], array_map(static fn (Individual $individual): string => $individual->xref(), $exact));

        $phonetic = $method->invoke($module, $tree, 'Smith', false, true);
        self::assertIsArray($phonetic);
        self::assertEqualsCanonicalizing(
            [$smith->xref(), $smyth->xref()],
            array_map(static fn (Individual $individual): string => $individual->xref(), $phonetic)
        );

        $daitch_mokotoff = $method->invoke($module, $tree, 'Smith', true, false);
        self::assertIsArray($daitch_mokotoff);
        self::assertEqualsCanonicalizing(
            [$smith->xref(), $smyth->xref()],
            array_map(static fn (Individual $individual): string => $individual->xref(), $daitch_mokotoff)
        );
    }
}
