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

namespace Fisharebest\Webtrees\Http;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Validate;
use SortDirection;

use function array_is_list;
use function is_string;

final readonly class DatatablesRequest
{
    /** @var list<array{int,SortDirection}> */
    public array $order;
    public string $search;

    /**
     * @param array<mixed> $search
     * @param array<mixed> $order
     */
    public function __construct(
        public int $draw = 0,
        public int $start = 0,
        public int $length = -1,
        array $search = [],
        array $order = [],
    ) {
        // DataTables uses -1 to request all rows.
        if ($draw < 0 || $start < 0 || $length < -1) {
            throw new HttpBadRequestException('Invalid DataTables pagination.');
        }

        $value = $search['value'] ?? '';
        if (!is_string($value)) {
            throw new HttpBadRequestException('Invalid DataTables search.');
        }
        $this->search = $value;

        if (!array_is_list($order)) {
            throw new HttpBadRequestException('Invalid DataTables order.');
        }

        (new Validate())->nestedStringArray($order, 'order');
        $columns = [];
        foreach ($order as $item) {
            $column = $item['column'] ?? '';
            if ((string) (int) $column !== $column || (int) $column < 0) {
                throw new HttpBadRequestException('Invalid DataTables sort column.');
            }

            $direction = match ($item['dir'] ?? '') {
                'asc'   => SortDirection::Ascending,
                'desc'  => SortDirection::Descending,
                default => throw new HttpBadRequestException('Invalid DataTables sort direction.'),
            };

            $columns[] = [(int) $column, $direction];
        }
        $this->order = $columns;
    }
}
