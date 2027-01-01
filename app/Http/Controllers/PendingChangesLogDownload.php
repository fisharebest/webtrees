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

use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function array_map;
use function implode;
use function str_replace;
use function response;

final class PendingChangesLogDownload
{
    public function __construct(
        private PendingChangesService $pending_changes_service,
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
        $rows = $this->pending_changes_service->changesQuery($tree, new LogDateRange($from, $to), $type, $oldged, $newged, $xref, $username)->get();

        $content = implode("\n", array_map(static fn (object $row): string =>
                // Convert to CSV
                implode(',', [
                '"' . $row->change_time . '"',
                '"' . $row->status . '"',
                '"' . $row->xref . '"',
                '"' . str_replace('"', '""', $row->old_gedcom) . '"',
                '"' . str_replace('"', '""', $row->new_gedcom) . '"',
                '"' . str_replace('"', '""', $row->user_name) . '"',
                '"' . str_replace('"', '""', $row->gedcom_name) . '"',
            ]), $rows));

        return response($content, HttpStatusCode::OK, [
            'content-type'        => 'text/csv; charset=UTF-8',
            'content-disposition' => 'attachment; filename="changes.csv"',
        ]);
    }
}
