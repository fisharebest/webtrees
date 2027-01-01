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
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function response;

final class PendingChangesLogDelete
{
    public function __construct(
        private PendingChangesService $pending_changes_service,
    ) {
    }

    public function post(
        Tree $tree,
        string $from = '',
        string $to = '',
        ChangeStatus|null $type = null,
        string $oldged = '',
        string $newged = '',
        string $xref = '',
        string $username = '',
    ): ResponseInterface {
        $matching_changes = $this->pending_changes_service->changesQuery($tree, new LogDateRange($from, $to), $type, $oldged, $newged, $xref, $username);

        DB::query(table: 'change')
            ->whereInSubquery('change_id', DB::query()->select('change_id')->fromSub($matching_changes, 'matching_changes'))
            ->delete();

        return response();
    }
}
