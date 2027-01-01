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

namespace Fisharebest\Webtrees;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;

use function checkdate;
use function preg_match;

final readonly class LogDateRange
{
    public function __construct(public string $from, public string $to)
    {
        if ($from !== '' && !$this->isValidDate($from)) {
            throw new HttpBadRequestException('Invalid log date.');
        }

        if ($to !== '' && !$this->isValidDate($to)) {
            throw new HttpBadRequestException('Invalid log date.');
        }
    }

    public function applyTo(QueryBuilder $query, string $column): QueryBuilder
    {
        $timezone = new DateTimeZone(Auth::user()->getPreference(UserInterface::PREF_TIME_ZONE, 'UTC'));
        $utc      = new DateTimeZone('UTC');

        if ($this->from !== '') {
            $start = new DateTimeImmutable($this->from, $timezone);
            $query = $query->whereGreaterThanOrEqual($column, $start->setTimezone($utc)->format('Y-m-d H:i:s'));
        }

        if ($this->to !== '') {
            // Add a calendar day before converting to UTC, including on daylight-saving transitions.
            $end = (new DateTimeImmutable($this->to, $timezone))->add(new DateInterval('P1D'));
            $query = $query->whereLessThan($column, $end->setTimezone($utc)->format('Y-m-d H:i:s'));
        }

        return $query;
    }

    private function isValidDate(string $date): bool
    {
        return preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts) === 1 &&
            checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
