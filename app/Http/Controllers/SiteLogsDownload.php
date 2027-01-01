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

namespace Fisharebest\Webtrees\Http\Controllers;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\SiteLogsService;
use Psr\Http\Message\ResponseInterface;

use function implode;
use function array_map;
use function str_replace;

final class SiteLogsDownload
{
    public function __construct(
        private SiteLogsService $site_logs_service,
    ) {
    }

    public function get(
        string $tree,
        string $from,
        string $to,
        string $type,
        string $text,
        string $ip,
        string $username,
    ): ResponseInterface {
        $content = $this->site_logs_service->logsQuery($tree, new LogDateRange($from, $to), $type, $text, $ip, $username)
            ->orderBy(DB::ascending('log_id'))
            ->get();

        $content = implode('', array_map(static fn (object $row): string => '"' . $row->log_time . '",' .
            '"' . $row->log_type . '",' .
            '"' . str_replace('"', '""', $row->log_message) . '",' .
            '"' . $row->ip_address . '",' .
            '"' . str_replace('"', '""', $row->user_name) . '",' .
            '"' . str_replace('"', '""', $row->gedcom_name) . '"' .
            "\n", $content));

        return Registry::responseFactory()->response($content, HttpStatusCode::OK, [
            'content-type'        => 'text/csv; charset=UTF-8',
            'content-disposition' => 'attachment; filename="webtrees-logs.csv"',
        ]);
    }
}
