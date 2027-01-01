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
use Fisharebest\Diff\Action;
use Fisharebest\Diff\MyersDiff;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\DatatablesRequest;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\LogDateRange;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function e;
use function explode;
use function implode;
use function preg_replace_callback;
use function strip_tags;

final class PendingChangesLogData
{
    private DatatablesService $datatables_service;

    private MyersDiff $myers_diff;

    private PendingChangesService $pending_changes_service;

    public function __construct(
        private UserInterface $user,
        DatatablesService $datatables_service,
        MyersDiff $myers_diff,
        PendingChangesService $pending_changes_service
    ) {
        $this->datatables_service      = $datatables_service;
        $this->myers_diff              = $myers_diff;
        $this->pending_changes_service = $pending_changes_service;
    }

    /**
     * @param array<mixed> $search
     * @param array<mixed> $order
     */
    public function post(
        Tree $tree,
        string $from = '',
        string $to = '',
        ChangeStatus|null $type = null,
        string $oldged = '',
        string $newged = '',
        string $xref = '',
        string $username = '',
        int $draw = 0,
        int $start = 0,
        int $length = -1,
        array $search = [],
        array $order = [],
    ): ResponseInterface {
        $query = $this->pending_changes_service->changesQuery($tree, new LogDateRange($from, $to), $type, $oldged, $newged, $xref, $username);

        $callback = function (object $row) use ($tree): array {
            $old_lines = $row->old_gedcom === '' ? [] : explode("\n", $row->old_gedcom);
            $new_lines = $row->new_gedcom === '' ? [] : explode("\n", $row->new_gedcom);

            $differences = $this->myers_diff->calculate($old_lines, $new_lines);
            $diff_lines  = [];

            foreach ($differences as [$line, $action]) {
                $diff_lines[] = match ($action) {
                    Action::Delete => '<del>' . e($line) . '</del>',
                    Action::Insert => '<ins>' . e($line) . '</ins>',
                    Action::Keep   => e($line),
                };
            }

            // Only convert valid xrefs to links
            $record = Registry::gedcomRecordFactory()->make($row->xref, $tree);

            $change_time = (new DateTimeImmutable($row->change_time, new DateTimeZone('UTC')))
                ->setTimezone(new DateTimeZone($this->user->getPreference(UserInterface::PREF_TIME_ZONE, 'UTC')))
                ->format('Y-m-d H:i:s T');

            return [
                $row->change_id,
                $change_time,
                I18N::translate($row->status),
                $record instanceof GedcomRecord ?
                    '<a href="' . e($record->url()) . '" title="' . e(strip_tags($record->fullName())) . '">' . e($record->xref()) . '</a>' :
                    e($row->xref),
                '<div class="gedcom-data" dir="ltr">' .
                preg_replace_callback(
                    '/@(' . Gedcom::REGEX_XREF . ')@/',
                    static function (array $match) use ($tree): string {
                        $record = Registry::gedcomRecordFactory()->make($match[1], $tree);

                        return $record instanceof GedcomRecord ?
                            '<a href="' . e($record->url()) . '" title="' . e(strip_tags($record->fullName())) . '">' . e($match[0]) . '</a>' :
                            '@<span class="text-bg-danger">' . e($match[1]) . '</span>@';
                    },
                    implode("\n", $diff_lines)
                ) .
                '</div>',
                $row->user_name,
                $row->gedcom_name,
            ];
        };

        return $this->datatables_service->handleQuery(
            new DatatablesRequest($draw, $start, $length, $search, $order),
            $query,
            [],
            [0 => 'change_id', 1 => 'change_time', 2 => 'status', 3 => 'xref', 5 => 'user_name', 6 => 'gedcom_name'],
            $callback,
            [],
        );
    }
}
