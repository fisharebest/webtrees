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

use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\ModuleDataFixInterface;
use Fisharebest\Webtrees\Services\DataFixService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function json_encode;
use function response;
use function route;

use const JSON_THROW_ON_ERROR;

final class DataFixUpdateAll
{
    // Process this number of records in each HTTP request
    private const int CHUNK_SIZE = 250;

    public function __construct(
        private DataFixService $data_fix_service,
        private ModuleService $module_service,
        private Validate $validate,
    ) {
    }

    public function post(
        ServerRequestInterface $request,
        Tree $tree,
        string $data_fix,
        string $start = '',
        string $end = '',
    ): ResponseInterface {
        $module = $this->module_service->findByName($data_fix);

        if (!$module instanceof ModuleDataFixInterface) {
            throw new HttpNotFoundException();
        }

        $params = (new RequestQuery($request))->all();
        if ($start !== '' || $end !== '') {
            $this->validate->xref($start, 'start');
            $this->validate->xref($end, 'end');
            $params['start'] = $start;
            $params['end']   = $end;
        } else {
            unset($params['start'], $params['end']);
        }

        $rows = $module->recordsToFix($tree, $params);

        if ($rows->isEmpty()) {
            return response([]);
        }

        if ($start === '') {
            return $this->createUpdateRanges($tree, $module, $rows, $params);
        }

        $records = $rows
            ->map(fn (object $row): GedcomRecord|null => $this->data_fix_service->getRecordByType($row->xref, $tree, $row->type))
            ->filterInstanceOf(GedcomRecord::class)
            ->filter(static fn (GedcomRecord $record): bool => !$record->isPendingDeletion() && $module->doesRecordNeedUpdate($record, $params));

        foreach ($records as $record) {
            $module->updateRecord($record, $params);
        }

        return response();
    }

    /**
     * @param Collection<object{xref:string,type:string}> $rows
     * @param array<string>                                   $params
     */
    private function createUpdateRanges(
        Tree $tree,
        ModuleDataFixInterface $module,
        Collection $rows,
        array $params
    ): ResponseInterface {
        $total = $rows->count();

        $updates = $rows
            ->chunk(self::CHUNK_SIZE)
            ->map(static function (Collection $chunk) use ($module, $params, $tree, $total): object {
                static $count = 0;

                $count += $chunk->count();

                $start = $chunk->first()->xref;
                $end   = $chunk->last()->xref;
                $url   = route(self::class, [
                        'tree'     => $tree,
                        'data_fix' => $module->name(),
                        'start'    => $start,
                        'end'      => $end,
                    ] + $params);

                return (object) [
                    'url'      => $url,
                    'percent'  => (100.0 * $count / $total) . '%',
                    'progress' => I18N::percentage($count / $total, 1),
                ];
            })
            ->array();

        return response(json_encode($updates, JSON_THROW_ON_ERROR));
    }
}
