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
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function date;
use function redirect;
use function route;

final class PendingChangesLog
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private TreeService $tree_service,
        private UserService $user_service,
    ) {
    }

    public function get(
        Tree $tree,
        string $from = '',
        string $to = '',
        ChangeStatus|null $type = null,
        string $oldged = '',
        string $newged = '',
        string $xref = '',
        string $username = '',
    ): ResponseInterface {
        $this->layout = 'layouts/administration';

        $trees = $this->tree_service->titles();
        $users = ['' => ''];

        foreach ($this->user_service->all() as $user) {
            $user_name         = $user->userName();
            $users[$user_name] = $user_name;
        }

        // First and last change in the database
        $earliest = DB::query()
            ->from('change')
            ->orderBy(DB::ascending('change_time'))
            ->value('change_time') ?? date('Y-m-d H:i:s');
        $latest = DB::query()
            ->from('change')
            ->orderBy(DB::descending('change_time'))
            ->value('change_time') ?? date('Y-m-d H:i:s');

        $utc      = new DateTimeZone('UTC');
        $timezone = new DateTimeZone($this->user->getPreference(UserInterface::PREF_TIME_ZONE, 'UTC'));
        $earliest = (new DateTimeImmutable($earliest, $utc))->setTimezone($timezone)->format('Y-m-d');
        $latest   = (new DateTimeImmutable($latest, $utc))->setTimezone($timezone)->format('Y-m-d');

        $dates = new LogDateRange($from, $to);

        return $this->viewResponse('admin/changes-log', [
            'earliest' => $earliest,
            'from'     => $dates->from === '' ? $earliest : $dates->from,
            'latest'   => $latest,
            'newged'   => $newged,
            'oldged'   => $oldged,
            'statuses' => $this->changeStatuses(),
            'title'    => I18N::translate('Changes log'),
            'to'       => $dates->to === '' ? $latest : $dates->to,
            'tree'     => $tree,
            'trees'    => $trees,
            'type'     => $type->value ?? '',
            'username' => $username,
            'users'    => $users,
            'xref'     => $xref,
        ]);
    }

    public function post(
        Tree $selected_tree,
        string $from,
        string $to,
        ChangeStatus|null $type,
        string $oldged,
        string $newged,
        string $xref,
        string $username,
    ): ResponseInterface {
        $dates = new LogDateRange($from, $to);

        return redirect(route(self::class, [
            'tree'     => $selected_tree,
            'from'     => $dates->from,
            'to'       => $dates->to,
            'type'     => $type->value ?? '',
            'oldged'   => $oldged,
            'newged'   => $newged,
            'xref'     => $xref,
            'username' => $username,
        ]));
    }

    /**
     * Labels for the various statuses.
     *
     * @return array<string,string>
     */
    private function changeStatuses(): array
    {
        return [
            ''                            => '',
            ChangeStatus::Accepted->value => ChangeStatus::Accepted->label(),
            ChangeStatus::Rejected->value => ChangeStatus::Rejected->label(),
            ChangeStatus::Pending->value  => ChangeStatus::Pending->label(),
        ];
    }
}
