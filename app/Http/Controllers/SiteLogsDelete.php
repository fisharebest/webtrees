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
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Services\SiteLogsService;
use Psr\Http\Message\ResponseInterface;

use function response;

final class SiteLogsDelete
{
    public function __construct(
        private SiteLogsService $site_logs_service,
    ) {
    }

    public function post(
        string $tree,
        string $from,
        string $to,
        string $type,
        string $text,
        string $ip,
        string $username,
    ): ResponseInterface {
        $matching_logs = $this->site_logs_service->logsQuery($tree, new LogDateRange($from, $to), $type, $text, $ip, $username);

        DB::query(table: 'log')
            ->whereInSubquery('log_id', DB::query()->select('log_id')->fromSub($matching_logs, 'matching_logs'))
            ->delete();

        return response();
    }
}
