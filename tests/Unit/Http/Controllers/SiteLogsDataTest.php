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
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\SiteLogsData;
use Fisharebest\Webtrees\Log;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\SiteLogsService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;

use function json_decode;
use function str_repeat;
use function strip_tags;

use const JSON_THROW_ON_ERROR;

#[CoversClass(SiteLogsData::class)]
class SiteLogsDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testLogMessageDisclosure(): void
    {
        $long_message = str_repeat('é', 300);
        Log::addErrorLog('Short <message>');
        Log::addErrorLog("Error <message>\r\n#0 <first>\r\n#1 second");
        Log::addErrorLog($long_message);

        $request = self::createRequest(HttpRequestMethod::POST->value, [
            'tree' => '', 'from' => '', 'to' => '', 'type' => 'error', 'text' => '', 'ip' => '', 'username' => '',
        ])->withParsedBody([
            'order' => [['column' => '0', 'dir' => 'asc']],
        ]);

        $controller = new SiteLogsData(new GuestUser(), new DatatablesService(), new SiteLogsService());
        $response   = $controller->post($request);
        $rows       = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)['data'];

        self::assertSame('<span class="ut">Short &lt;message&gt;</span>', $rows[0][3]);
        self::assertStringContainsString('<summary>Error &lt;message&gt;</summary>', $rows[1][3]);
        self::assertStringContainsString("#0 &lt;first&gt;<br />\n#1 second", $rows[1][3]);
        self::assertStringContainsString('<details', $rows[2][3]);
        self::assertSame($long_message, strip_tags($rows[2][3]));
    }

    public function testResponse(): void
    {
        $request = self::createRequest(
            HttpRequestMethod::GET->value,
            ['tree' => 'a', 'from' => 'b', 'to' => 'c', 'type' => 'd', 'text' => 'e', 'ip' => 'f', 'username' => 'g'],
        );

        $query = DB::query()->select('*')->from('log');

        $site_logs_service = self::createStub(SiteLogsService::class);
        $site_logs_service->method('logsQuery')->willReturn($query);

        $response = self::createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(HttpStatusCode::OK->value);

        $data_tables_service = self::createStub(DatatablesService::class);
        $data_tables_service->method('handleQuery')->willReturn($response);

        $controller = new SiteLogsData(self::createStub(UserInterface::class), $data_tables_service, $site_logs_service);
        $response   = $controller->post($request);

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
    }
}
