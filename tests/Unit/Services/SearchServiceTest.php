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

    public function testSearchesReturnCollections(): void
    {
        $tree_service = new TreeService(new GedcomImportService());
        $search_service = new SearchService($tree_service);
        $tree = $this->importTree('demo.ged');

        $user = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);

        $result = $search_service->searchFamilies([$tree], ['windsor'])->array();
        self::assertCount(4, $result);

        $result = $search_service->searchFamilyNames([$tree], ['victoria', 'albert'])->array();
        self::assertCount(1, $result);

        $result = $search_service->searchIndividuals([$tree], ['windsor'])->array();
        self::assertCount(20, $result);

        $result = $search_service->searchIndividualNames([$tree], ['cavendish'])->array();
        self::assertCount(2, $result);

        $tree->createIndividual("0 @@ INDI\n1 NAME Alice /SearchCandidateOne/\n1 NAME Alice /SearchCandidateTwo/");
        $result = $search_service->searchIndividualNames([$tree], ['SearchCandidate'])->array();
        self::assertCount(1, $result);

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
}
