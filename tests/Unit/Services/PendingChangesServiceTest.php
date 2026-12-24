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
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PendingChangesService::class)]
class PendingChangesServiceTest extends TestCase
{
    protected static bool $uses_database = true;

    public function testAcceptAndRejectChangesForRecord(): void
    {
        $import_service = new GedcomImportService();
        $service        = new PendingChangesService($import_service);
        $tree           = (new TreeService($import_service))->create('family', 'Family');
        $user           = (new UserService())->create('editor', 'Editor', 'editor@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '0');
        Auth::login($user);

        $record = $tree->createIndividual("0 @@ INDI\n1 NAME First /Name/");
        $record->updateRecord("0 @" . $record->xref() . "@ INDI\n1 NAME Second /Name/", false);

        $changes = DB::table('change')
            ->where('gedcom_id', '=', $tree->id())
            ->where('xref', '=', $record->xref())
            ->orderBy('change_id');
        [$first, $second] = $changes->pluck('change_id')->all();

        $service->acceptChange($record, (string) $first);
        self::assertSame(['accepted', 'pending'], $changes->pluck('status')->all());

        $service->rejectChange($record, (string) $second);
        self::assertSame(['accepted', 'rejected'], $changes->pluck('status')->all());
    }
}
