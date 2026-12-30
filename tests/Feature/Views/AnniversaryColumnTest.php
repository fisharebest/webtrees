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

namespace Fisharebest\Webtrees\Tests\Feature\Views;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversNothing;

use function date;
use function view;

#[CoversNothing]
class AnniversaryColumnTest extends TestCase
{
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        (new ModuleService())->bootModules(new WebtreesTheme());

        $tree_service = new TreeService(new GedcomImportService());
        $this->tree   = $tree_service->create('name', 'title');

        $user_service = new UserService(new SystemClock());
        $user         = $user_service->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);
    }

    public function testFamilyListOmitsMarriageAnniversary(): void
    {
        $family = $this->tree->createFamily("0 @@ FAM\n1 MARR\n2 DATE 1 JAN 1780");

        $html = view('lists/families-table', ['families' => new Collection([$family]), 'tree' => $this->tree]);

        self::assertStringNotContainsString(view('icons/anniversary'), $html);
        self::assertStringContainsString('1780', $html);
    }

    public function testIndividualListShowsAgeAtDeathWithoutAnniversaries(): void
    {
        $individual = $this->tree->createIndividual("0 @@ INDI\n1 NAME John /Doe/\n1 BIRT\n2 DATE 18 DEC 1755\n1 DEAT\n2 DATE 1 JAN 1800\n2 PLAC York");

        $html = view('lists/individuals-table', ['individuals' => new Collection([$individual]), 'sosa' => false, 'tree' => $this->tree]);

        self::assertStringNotContainsString(view('icons/anniversary'), $html);
        self::assertMatchesRegularExpression('~<th>Death</th>\s*<th>Place</th>\s*<th[^>]*>Last change</th>\s*<th[^>]*>Age</th>~', $html);
        self::assertMatchesRegularExpression('~<td data-sort="York">.*?<td class="text-center" data-sort="\d+">\s*44\s*</td>~s', $html);
    }

    public function testIndividualListShowsCurrentAgeOnlyForLivingPeople(): void
    {
        $year = (int) date('Y') - 32;
        $living = $this->tree->createIndividual("0 @@ INDI\n1 NAME Jane /Doe/\n1 BIRT\n2 DATE 1 JAN " . $year);
        $dead = $this->tree->createIndividual("0 @@ INDI\n1 NAME John /Doe/\n1 BIRT\n2 DATE 1 JAN " . $year . "\n1 DEAT Y");

        $html = view('lists/individuals-table', ['individuals' => new Collection([$living, $dead]), 'sosa' => false, 'tree' => $this->tree]);

        self::assertMatchesRegularExpression('/<td class="text-center" data-sort="\d+">\s*32\s*<\/td>/', $html);
        self::assertMatchesRegularExpression('/<td class="text-center" data-sort="-1">\s*<\/td>/', $html);
    }
}
