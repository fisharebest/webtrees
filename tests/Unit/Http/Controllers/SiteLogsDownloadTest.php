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
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\SiteLogsDownload;
use Fisharebest\Webtrees\Services\SiteLogsService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function date;

#[CoversClass(SiteLogsDownload::class)]
class SiteLogsDownloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testDownloadUsesLocalMidnightsAcrossDaylightSaving(): void
    {
        (new GuestUser())->setPreference(UserInterface::PREF_TIME_ZONE, 'America/New_York');

        $messages = [
            '2024-03-10 04:59:59' => 'before',
            '2024-03-10 05:00:00' => 'first',
            '2024-03-11 03:59:59' => 'last',
            '2024-03-11 04:00:00' => 'after',
        ];

        foreach ($messages as $time => $message) {
            DB::query(table: 'log')->insert([
                'log_time'    => $time,
                'log_type'    => 'edit',
                'log_message' => $message,
                'ip_address'  => '127.0.0.1',
            ]);
        }

        $controller = new SiteLogsDownload(new SiteLogsService());
        $response   = $controller->get('', '2024-03-10', '2024-03-10', 'edit', '', '', '');
        $content    = (string) $response->getBody();

        self::assertStringNotContainsString('"before"', $content);
        self::assertStringContainsString('"first"', $content);
        self::assertStringContainsString('"last"', $content);
        self::assertStringNotContainsString('"after"', $content);
    }

    public function testResponse(): void
    {
        DB::query(table: 'log')->insert([
            'log_time'    => date('Y-m-d H:i:s'),
            'log_type'    => 'edit',
            'log_message' => 'foo,bar',
            'ip_address'  => '127.0.0.1',
        ]);

        $controller = new SiteLogsDownload(new SiteLogsService());
        $response   = $controller->get('<--->', '', '', 'edit', 'foo', '127.', '<--->');

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        self::assertSame('text/csv; charset=UTF-8', $response->getHeaderLine('content-type'));
        self::assertSame('attachment; filename="webtrees-logs.csv"', $response->getHeaderLine('content-disposition'));
        self::assertStringContainsString('"foo,bar"', (string) $response->getBody());
    }
}
