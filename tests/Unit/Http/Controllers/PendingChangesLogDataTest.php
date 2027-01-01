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

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\PendingChangesLogData;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function json_decode;

use const JSON_THROW_ON_ERROR;

#[CoversClass(PendingChangesLogData::class)]
class PendingChangesLogDataTest extends TestCase
{
    public function testSortsFilteredChangesByUsername(): void
    {
        self::createDatabase();
        Registry::container()->set(UserInterface::class, new GuestUser());
        $tree = Registry::container()->get(TreeService::class)->create('family', 'Family');
        $users = Registry::container()->get(UserService::class);

        foreach (['alice', 'bob'] as $name) {
            $user = $users->create($name, $name, $name . '@example.org', 'secret');
            foreach (['accepted', 'pending'] as $status) {
                DB::query(table: 'change')->insert([
                    'change_time' => DB::now(),
                    'gedcom_id'   => $tree->id(),
                    'xref'        => 'I1',
                    'status'      => $status,
                    'old_gedcom'  => '',
                    'new_gedcom'  => '0 @I1@ INDI',
                    'user_id'     => $user->id(),
                ]);
            }
        }

        $response = Registry::container()->get(PendingChangesLogData::class)->post(
            $tree,
            type: ChangeStatus::Accepted,
            length: 1,
            order: [['column' => '5', 'dir' => 'desc']],
        );
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(2, $data['recordsTotal']);
        self::assertCount(1, $data['data']);
        self::assertSame('bob', $data['data'][0][5]);
    }
}
