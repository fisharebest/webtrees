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

use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\PendingChangesLog;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

use function date;
use function route;

#[CoversClass(PendingChangesLog::class)]
class PendingChangesLogTest extends TestCase
{
    public function testDateRangeUsesFirstAndLastChanges(): void
    {
        self::createDatabase();

        $tree_service = new TreeService(new GedcomImportService());
        $user_service = new UserService(new SystemClock());
        $tree         = $tree_service->create('name', 'title');
        $user         = $user_service->create('user', 'User', 'user@example.com', 'secret');

        $controller = new PendingChangesLog(new GuestUser(), $tree_service, $user_service);

        $empty_response = $controller->get($tree);
        $today          = date('Y-m-d');
        self::assertStringContainsString('max="' . $today . '" min="' . $today . '"', (string) $empty_response->getBody());

        DB::query(table: 'change')->insertBatch([
            [
                'change_time' => '2024-06-15 12:00:00.400741',
                'gedcom_id'   => $tree->id(),
                'xref'        => 'X1',
                'old_gedcom'  => '',
                'new_gedcom'  => '0 @X1@ INDI',
                'user_id'     => $user->id(),
            ],
            [
                'change_time' => '2020-03-10 09:00:00',
                'gedcom_id'   => $tree->id(),
                'xref'        => 'X2',
                'old_gedcom'  => '',
                'new_gedcom'  => '0 @X2@ INDI',
                'user_id'     => $user->id(),
            ],
        ]);

        $response = $controller->get($tree);

        self::assertStringContainsString('name="selected_tree"', (string) $response->getBody());
        self::assertStringContainsString('max="2024-06-15" min="2020-03-10"', (string) $response->getBody());
        self::assertStringContainsString('name="from" value="2020-03-10"', (string) $response->getBody());
        self::assertStringContainsString('name="to" value="2024-06-15"', (string) $response->getBody());
    }

    public function testRedirectUsesSelectedTreeInsteadOfRouteTree(): void
    {
        self::createDatabase();
        Registry::container()->set(UserInterface::class, new GuestUser());
        $trees    = Registry::container()->get(TreeService::class);
        $current  = $trees->create('current', 'Current');
        $selected = $trees->create('selected', 'Selected');
        $filters  = [
            'from' => '2024-02-29', 'to' => '2024-03-01', 'type' => 'accepted',
            'oldged' => 'old', 'newged' => 'new', 'xref' => 'I1', 'username' => 'alice',
        ];
        $request = self::createRequest('POST', params: ['selected_tree' => $selected->name()] + $filters, attributes: ['tree' => $current])
            ->withAttribute('route', new Route('/', PendingChangesLog::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame(route(PendingChangesLog::class, ['tree' => $selected] + $filters), $response->getHeaderLine('Location'));
    }
}
