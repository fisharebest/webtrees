<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2025 webtrees development team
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

namespace Fisharebest\Webtrees\Http\RequestHandlers;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\TestCase;

/**
 * @covers \Fisharebest\Webtrees\Http\RequestHandlers\SearchReplaceAction
 */
class SearchReplaceActionTest extends TestCase
{
    protected static bool $uses_database = true;

    /**
     * @testWith ["all"]
     *           ["name"]
     *           ["place"]
     */
    public function testEditorUpdatesOnlyUnlockedRecords(string $context): void
    {
        $import_service = new GedcomImportService();
        $tree_service   = new TreeService($import_service);
        $tree           = $tree_service->create('family', 'Family');
        $user           = (new UserService())->create('editor', 'Editor', 'editor@example.com', 'secret');
        $tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, UserInterface::ROLE_EDITOR);
        Auth::login($user);

        $facts = "1 NAME York /Smith/\n1 BIRT\n2 PLAC York, England\n1 DEAT Y";
        $import_service->importRecord("0 @I1@ INDI\n" . $facts . "\n1 RESN LOCKED", $tree, true);
        $import_service->importRecord("0 @I2@ INDI\n" . $facts, $tree, true);
        $request = self::createRequest('POST', [], [
            'search'  => 'York',
            'replace' => 'Leeds',
            'context' => $context,
        ], [], ['tree' => $tree]);

        (new SearchReplaceAction(new SearchService($tree_service)))->handle($request);

        $changes = DB::table('change')->pluck('new_gedcom', 'xref');
        self::assertSame(['I2'], $changes->keys()->all());
        $gedcom = $changes->get('I2');
        self::assertIsString($gedcom);
        self::assertStringContainsString('Leeds', $gedcom);
    }
}
