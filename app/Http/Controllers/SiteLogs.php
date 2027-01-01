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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Services\SiteLogsService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;
use Psr\Http\Message\ResponseInterface;

use function date;
use function max;
use function min;
use function redirect;
use function route;

final class SiteLogs
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private TreeService $tree_service,
        private UserService $user_service,
    ) {
    }

    public function get(
        string $tree = '',
        string $from = '',
        string $to = '',
        string $type = '',
        string $text = '',
        string $ip = '',
        string $username = '',
    ): ResponseInterface {
        $this->layout = 'layouts/administration';

        // First and last log entries in the user's time zone.
        $earliest = DB::query()
            ->from('log')
            ->orderBy(DB::ascending('log_time'))
            ->value('log_time') ?? date('Y-m-d H:i:s');
        $latest = DB::query()
            ->from('log')
            ->orderBy(DB::descending('log_time'))
            ->value('log_time') ?? date('Y-m-d H:i:s');

        $utc      = new DateTimeZone('UTC');
        $timezone = new DateTimeZone($this->user->getPreference(UserInterface::PREF_TIME_ZONE, 'UTC'));
        $earliest = (new DateTimeImmutable($earliest, $utc))->setTimezone($timezone)->format('Y-m-d');
        $latest   = (new DateTimeImmutable($latest, $utc))->setTimezone($timezone)->format('Y-m-d');

        $dates = new LogDateRange($from, $to);
        $from  = min(max($dates->from, $earliest), $latest);
        $to    = $dates->to === '' ? $latest : min(max($from, $dates->to), $latest);

        $user_options = $this->user_service->all()->mapWithKeys(static fn (User $user): array => [$user->userName() => $user->userName()]);
        $user_options->prepend(SiteLogsService::NO_ASSOCIATION, SiteLogsService::NO_ASSOCIATION);
        $user_options->prepend('', '');

        $tree_options = $this->tree_service->all()->mapWithKeys(static fn (Tree $tree): array => [$tree->name() => $tree->title()]);
        $tree_options->prepend(SiteLogsService::NO_ASSOCIATION, SiteLogsService::NO_ASSOCIATION);
        $tree_options->prepend('', '');

        $title = I18N::translate('Website logs');

        return $this->viewResponse('admin/site-logs', [
            'earliest'     => $earliest,
            'from'         => $from,
            'tree'         => $tree,
            'ip'           => $ip,
            'latest'       => $latest,
            'tree_options' => $tree_options,
            'title'        => $title,
            'to'           => $to,
            'text'         => $text,
            'type'         => $type,
            'username'     => $username,
            'user_options' => $user_options,
        ]);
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
        $dates = new LogDateRange($from, $to);

        return redirect(route(self::class, [
            'tree'     => $tree,
            'from'     => $dates->from,
            'to'       => $dates->to,
            'type'     => $type,
            'text'     => $text,
            'ip'       => $ip,
            'username' => $username,
        ]));
    }
}
