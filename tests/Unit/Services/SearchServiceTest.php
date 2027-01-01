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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Place;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;

#[CoversClass(SearchService::class)]
class SearchServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testAdvancedSearchMatchesIndividualAndFamilyDates(): void
    {
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('dates', 'Dates');
        $search = new SearchService($trees);

        $import->importRecord("0 @I1@ INDI\n1 BIRT\n2 DATE 1 JAN 1990\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 BIRT\n2 DATE 2 FEB 1989\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 MARR\n2 DATE 3 MAR 2015", $tree, true);

        $birth    = ['INDI:BIRT:DATE' => '1990'];
        $marriage = ['FAM:MARR:DATE' => '2015'];

        self::assertCount(1, $search->searchIndividualsAdvanced($tree, $birth, []));
        self::assertCount(2, $search->searchIndividualsAdvanced($tree, $marriage, []));
        $results = $search->searchIndividualsAdvanced($tree, $birth + $marriage, []);
        self::assertCount(1, $results);
        self::assertSame('I1', $results->first()->xref());
        self::assertCount(0, $search->searchIndividualsAdvanced($tree, $birth + ['FAM:MARR:DATE' => '2016'], []));
    }

    public function testAdvancedSearchMatchesPlacesToTheirEvents(): void
    {
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('places', 'Places');
        $search = new SearchService($trees);

        $import->importRecord("0 @I1@ INDI\n1 NAME Alice /Smith/\n1 BIRT\n2 PLAC Paris, France\n1 DEAT\n2 PLAC Rome, Italy\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Bob /Smith/\n1 BIRT\n2 PLAC Rome, Italy\n1 DEAT\n2 PLAC Paris, France", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I1@\n1 MARR\n2 PLAC London, England", $tree, true);

        $fields = [
            'INDI:BIRT:PLAC' => (string) (new Place('France', $tree))->id(),
            'INDI:DEAT:PLAC' => (string) (new Place('Rome, Italy', $tree))->id(),
            'FAM:MARR:PLAC'  => (string) (new Place('London, England', $tree))->id(),
        ];

        foreach ($fields as $field => $value) {
            $results = $search->searchIndividualsAdvanced($tree, [$field => $value], []);
            self::assertCount(1, $results, $field);
            self::assertSame('I1', $results->first()->xref());
        }

        $results = $search->searchIndividualsAdvanced($tree, $fields, []);
        self::assertCount(1, $results);
        self::assertSame('I1', $results->first()->xref());
    }

    public function testFamilySearchPaginatesVisibleFamiliesByPreferredName(): void
    {
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('families', 'Families');
        $search = new SearchService($trees);

        $import->importRecord("0 @I1@ INDI\n1 NAME John /Zimmer/\n1 NAME Jack /Adams/\n1 NAME Jack /Allen/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Jack /Brown/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I3@ INDI\n1 NAME Mary /Jones/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I3@", $tree, true);
        $import->importRecord("0 @F3@ FAM\n1 HUSB @I2@", $tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I2@", $tree, true);
        $import->importRecord("0 @F4@ FAM\n1 HUSB @I2@\n1 RESN privacy", $tree, true);

        $xref = static fn (Family $family): string => $family->xref();
        self::assertSame(['F2', 'F3', 'F1'], $search->searchFamilyNames([$tree], ['Jack'])->map($xref)->array());
        self::assertSame(['F1'], $search->searchFamilyNames([$tree], ['Jack'], 2, 1)->map($xref)->array());
        self::assertSame(['F1'], $search->searchFamilyNames([$tree], ['Jack', 'Mary'])->map($xref)->array());
    }

    public function testIndividualAutocompletePaginatesByFirstMatchingName(): void
    {
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('names', 'Names');
        $search = new SearchService($trees);

        $import->importRecord("0 @I1@ INDI\n1 NAME Jack /Zimmer/\n1 NAME Jack /Adams/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I3@ INDI\n1 NAME Jane /Aaron/\n1 NAME Jack /Brown/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Jack /Brown/\n1 DEAT Y", $tree, true);

        $xref = static fn (Individual $individual): string => $individual->xref();
        self::assertSame(['I1', 'I2', 'I3'], $search->searchIndividualNames([$tree], ['Jack'])->map($xref)->array());
        self::assertSame(['I3'], $search->searchIndividualNames([$tree], ['Jack'], 2, 2)->map($xref)->array());
    }

    public function testSearchesReturnCollections(): void
    {
        $tree_service = new TreeService(new GedcomImportService());
        $search_service = new SearchService($tree_service);
        $tree = $this->importTree('demo.ged');

        $user = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $result = $search_service->searchFamilies([$tree], ['windsor'])->array();
        self::assertCount(4, $result);

        $result = $search_service->searchFamilyNames([$tree], ['victoria', 'albert'])->array();
        self::assertCount(1, $result);

        $result = $search_service->searchIndividuals([$tree], ['windsor'])->array();
        self::assertCount(20, $result);

        $result = $search_service->searchIndividualNames([$tree], ['cavendish'])->array();
        self::assertCount(2, $result);

        $result = $search_service->searchMedia([$tree], ['windsor'])->array();
        self::assertCount(4, $result);

        $result = $search_service->searchNotes([$tree], ['windsor'])->array();
        self::assertCount(0, $result);

        $result = $search_service->searchRepositories([$tree], ['national'])->array();
        self::assertCount(1, $result);

        $result = $search_service->searchSources([$tree], ['england'])->array();
        self::assertCount(1, $result);

        $result = $search_service->searchSourcesByName([$tree], ['england'])->array();
        self::assertCount(1, $result);

        $result = $search_service->searchSubmitters([$tree], ['greg'])->array();
        self::assertCount(1, $result);

        $result = $search_service->searchPlaces($tree, 'westminster')->array();
        self::assertCount(1, $result);
    }

    public function testSurnameAutocompleteReturnsDistinctMatchesInOrder(): void
    {
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('names', 'Names');
        $search = new SearchService($trees);

        $import->importRecord("0 @I1@ INDI\n1 NAME Jo /Sparks/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Pat /Spalding/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I3@ INDI\n1 NAME Kim /Spalding/\n1 DEAT Y", $tree, true);

        self::assertSame(['Spalding', 'Sparks'], $search->searchSurnames([$tree], ['spa'], 0, 10)->array());
        self::assertSame(['Sparks'], $search->searchSurnames([$tree], ['spa'], 1, 1)->array());
    }
}
