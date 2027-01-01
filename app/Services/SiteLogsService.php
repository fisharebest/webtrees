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

namespace Fisharebest\Webtrees\Services;

use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\LogDateRange;

use function addcslashes;

/**
 * Manage site logs
 */
class SiteLogsService
{
    public const string NO_ASSOCIATION = '<--->';

    public function logsQuery(
        string $tree,
        LogDateRange $dates,
        string $type,
        string $text,
        string $ip,
        string $username,
    ): QueryBuilder {
        $query = DB::query()
            ->select(
                'log.*',
                DB::alias(DB::coalesce(DB::column('user_name'), DB::value(self::NO_ASSOCIATION)), 'user_name'),
                DB::alias(DB::coalesce(DB::column('gedcom_name'), DB::value(self::NO_ASSOCIATION)), 'gedcom_name'),
            )
            ->from('log')
            ->leftJoin('user', ['user.user_id' => 'log.user_id'])
            ->leftJoin('gedcom', ['gedcom.gedcom_id' => 'log.gedcom_id']);

        $query = $dates->applyTo($query, 'log_time');

        if ($type !== '') {
            $query = $query->whereEqual('log_type', $type);
        }

        if ($text !== '') {
            $query = $query->whereLike('log_message', '%' . addcslashes($text, '\\%_') . '%');
        }

        if ($ip !== '') {
            $query = $query->whereLike('ip_address', addcslashes($ip, '\\%_') . '%');
        }

        if ($username === self::NO_ASSOCIATION) {
            $query = $query->whereNull('user.user_id');
        } elseif ($username !== '') {
            $query = $query->whereEqual('user_name', $username);
        }

        if ($tree === self::NO_ASSOCIATION) {
            $query = $query->whereNull('gedcom.gedcom_id');
        } elseif ($tree !== '') {
            $query = $query->whereEqual('gedcom_name', $tree);
        }

        return $query;
    }
}
