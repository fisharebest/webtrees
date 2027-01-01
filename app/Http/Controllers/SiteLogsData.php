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

use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\DatatablesRequest;
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\SiteLogsService;
use Psr\Http\Message\ResponseInterface;

use function e;
use function explode;
use function mb_substr;
use function nl2br;
use function str_replace;
use function strlen;
use function substr;
use function trim;

final class SiteLogsData
{
    private DatatablesService $datatables_service;

    private SiteLogsService $site_logs_service;

    public function __construct(
        private UserInterface $user,
        DatatablesService $datatables_service,
        SiteLogsService $site_logs_service
    ) {
        $this->datatables_service = $datatables_service;
        $this->site_logs_service  = $site_logs_service;
    }

    private function formatMessage(string $message): string
    {
        // The first line of an exception contains the message and file location.
        $message = trim(str_replace("\r\n", "\n", $message), "\n");
        $summary = explode("\n", mb_substr($message, 0, 200), 2)[0];

        if ($summary === $message) {
            return '<span class="ut">' . e($message) . '</span>';
        }

        $offset = strlen($summary);
        if ($message[$offset] === "\n") {
            ++$offset;
        }

        return '<details class="ut"><summary>' . e($summary) . '</summary>' .
            nl2br(e(substr($message, $offset))) . '</details>';
    }

    /**
     * @param array<mixed> $search
     * @param array<mixed> $order
     */
    public function post(
        string $tree,
        string $from,
        string $to,
        string $type,
        string $text,
        string $ip,
        string $username,
        int $draw = 0,
        int $start = 0,
        int $length = -1,
        array $search = [],
        array $order = [],
    ): ResponseInterface {
        $query = $this->site_logs_service->logsQuery($tree, new LogDateRange($from, $to), $type, $text, $ip, $username);

        return $this->datatables_service->handleQuery(
            new DatatablesRequest($draw, $start, $length, $search, $order),
            $query,
            [],
            ['log_id', 'log_time', 'log_type', 'log_message', 'ip_address', 'user_name', 'gedcom_name'],
            function (object $row): array {
                $log_time = (new DateTimeImmutable($row->log_time, new DateTimeZone('UTC')))
                    ->setTimezone(new DateTimeZone($this->user->getPreference(UserInterface::PREF_TIME_ZONE, 'UTC')))
                    ->format('Y-m-d H:i:s T');

                return [
                    $row->log_id,
                    $log_time,
                    $row->log_type,
                    $this->formatMessage($row->log_message),
                    e($row->ip_address),
                    '<span class="ut">' . e($row->user_name) . '</span>',
                    '<span class="ut">' . e($row->gedcom_name) . '</span>',
                ];
            },
            [],
        );
    }
}
