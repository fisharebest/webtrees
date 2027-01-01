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

use Fisharebest\Database\Query\Value;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\DatatablesRequest;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\UserService;
use Psr\Http\Message\ResponseInterface;

use function date;
use function e;
use function view;

final class UserListData
{
    public function __construct(
        private UserInterface $user,
        private DatatablesService $datatables_service,
        private UserService $user_service
    ) {
    }

    /**
     * @param array<mixed> $search
     * @param array<mixed> $order
     */
    public function post(
        int $draw = 0,
        int $start = 0,
        int $length = -1,
        array $search = [],
        array $order = [],
    ): ResponseInterface {
        $query = DB::query()
            ->select(
                'user.user_id AS edit_menu', // Hidden column
                'user.user_id',
                'user_name',
                'real_name',
                'email',
                'us1.setting_value AS language',
                'us2.setting_value AS registered_at_sort', // Hidden column
                'us2.setting_value AS registered_at',
                'us3.setting_value AS active_at_sort', // Hidden column
                'us3.setting_value AS active_at',
                'us4.setting_value AS verified',
                'us5.setting_value AS verified_by_admin',
            )
            ->from('user')
            ->leftJoin('user_setting AS us1', ['us1.user_id' => 'user.user_id', 'us1.setting_name' => new Value('language')])
            ->leftJoin('user_setting AS us2', ['us2.user_id' => 'user.user_id', 'us2.setting_name' => new Value(UserInterface::PREF_TIMESTAMP_REGISTERED)])
            ->leftJoin('user_setting AS us3', ['us3.user_id' => 'user.user_id', 'us3.setting_name' => new Value(UserInterface::PREF_TIMESTAMP_ACTIVE)])
            ->leftJoin('user_setting AS us4', ['us4.user_id' => 'user.user_id', 'us4.setting_name' => new Value(UserInterface::PREF_IS_EMAIL_VERIFIED)])
            ->leftJoin('user_setting AS us5', ['us5.user_id' => 'user.user_id', 'us5.setting_name' => new Value(UserInterface::PREF_IS_ACCOUNT_APPROVED)])
            ->whereGreaterThan('user.user_id', 0);

        $search_columns = ['user_name', 'real_name', 'email'];
        $sort_columns   = [];

        $languages = I18N::allLanguages();

        $callback = function (object $row) use ($languages): array {
            $user  = $this->user_service->find((int) $row->user_id);
            $datum = [
                view('admin/users-table-options', ['self' => $this->user, 'user' => $user]),
                $row->user_id,
                '<bdi>' . e($row->user_name) . '</bdi>',
                '<bdi>' . e($row->real_name) . '</bdi>',
                '<a href="mailto:' . e($row->email) . '">' . e($row->email) . '</a>',
                $languages[$row->language] ?? $row->language,
                $row->registered_at,
                $row->registered_at ? view('components/datetime-diff', ['timestamp' => Registry::timestampFactory()->fromEpoch((int) $row->registered_at)]) : '',
                $row->active_at,
                $row->active_at ? view('components/datetime-diff', ['timestamp' => Registry::timestampFactory()->fromEpoch((int) $row->active_at)]) : I18N::translate('Never'),
                $row->verified ? I18N::translate('yes') : I18N::translate('no'),
                $row->verified_by_admin ? I18N::translate('yes') : I18N::translate('no'),
            ];

            // Highlight old registrations.
            if ((int) $row->verified === 0 && date('U') - $datum[6] > 604800) {
                $datum[7] = '<span class="text-danger">' . $datum[7] . '</span>';
            }

            return $datum;
        };

        return $this->datatables_service->handleQuery(
            new DatatablesRequest($draw, $start, $length, $search, $order),
            $query,
            $search_columns,
            $sort_columns,
            $callback,
            [DB::ordinal(1)],
        );
    }
}
