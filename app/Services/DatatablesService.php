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

use Closure;
use Fisharebest\Database\Query\Clauses\ColumnOrderClause;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Ordinal;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\DatatablesRequest;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;
use SortDirection;

use function addcslashes;
use function array_map;
use function count;
use function response;
use function stripos;
use function strtr;

/**
 * Paginate and search queries for datatables.
 *
 * @link https://www.datatables.net/usage/server-side
 */
class DatatablesService
{
    /**
     * Apply filtering and pagination to a collection, and generate a response suitable for datatables.
     *
     * @param Collection<mixed>        $collection     All the data.
     * @param array<string>|array<int> $search_columns The names of searchable columns.
     * @param array<string>|array<int> $sort_columns   Sort column mapping.
     * @param Closure(mixed): array<array-key, mixed> $callback Converts a row-object to an array-of-columns.
     */
    public function handleCollection(
        DatatablesRequest $request,
        Collection $collection,
        array $search_columns,
        array $sort_columns,
        Closure $callback,
    ): ResponseInterface {
        $search = $request->search;

        // Count unfiltered records
        $recordsTotal = $collection->count();

        // Filtering
        if ($search !== '' && $search_columns !== []) {
            $collection = $collection->filter(static function (array $row) use ($search, $search_columns): bool {
                foreach ($search_columns as $search_column) {
                    if (stripos($row[$search_column], $search) !== false) {
                        return true;
                    }
                }

                return false;
            });
        }

        // Sorting
        $orders = [];
        foreach ($request->order as [$column, $direction]) {
            $key = $sort_columns[$column] ?? throw new HttpBadRequestException('Invalid DataTables sort column.');
            $orders[] = [$key, $direction];
        }

        if ($orders !== []) {
            $collection = $collection->sort(static function (array $row1, array $row2) use ($orders): int {
                foreach ($orders as [$key, $direction]) {
                    if ($direction === SortDirection::Ascending) {
                        $comparison = $row1[$key] <=> $row2[$key];
                    } else {
                        $comparison = $row2[$key] <=> $row1[$key];
                    }

                    if ($comparison !== 0) {
                        return $comparison;
                    }
                }

                return 0;
            });
        }

        // Paginating
        $recordsFiltered = $collection->count();

        if ($request->length > 0) {
            $data = $collection->slice($request->start, $request->length);
        } else {
            $data = $collection;
        }

        $data = $data->map($callback)->values()->array();

        return response([
            'draw'            => $request->draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
        ]);
    }

    /**
     * Apply filtering and pagination to a database query, and generate a response suitable for datatables.
     *
     * @param QueryBuilder            $query          A query to fetch the unfiltered rows and columns.
     * @param array<string>           $search_columns The names of searchable columns.
     * @param array<string|Expression> $sort_columns  Sort column mapping.
     * @param Closure                 $callback       Converts a row-object to an array-of-columns.
     * @param list<ColumnOrderClause|Expression|Ordinal|string> $default_sort Applied after any user-specified sort.
     */
    public function handleQuery(
        DatatablesRequest $request,
        QueryBuilder $query,
        array $search_columns,
        array $sort_columns,
        Closure $callback,
        array $default_sort,
    ): ResponseInterface {
        $search = $request->search;

        // Count unfiltered records
        $recordsTotal = $query->count();

        // Filtering
        if ($search !== '' && $search_columns !== []) {
            $query = $query->whereNested(static function (QueryBuilder $nested_query) use ($search, $search_columns): QueryBuilder {
                $like = '%' . addcslashes($search, '\\%_') . '%';
                $like = strtr($like, [' ' => '%']);

                foreach ($search_columns as $search_column) {
                    $nested_query = $nested_query->orWhereILike($search_column, $like);
                }

                return $nested_query;
            });
        }

        // Sorting
        $orders = [];
        foreach ($request->order as [$column, $direction]) {
            // Without a mapping, DataTables indexes correspond to one-based SQL ordinals.
            if ($sort_columns === [] && $column < count($query->getColumns())) {
                $sort_column = DB::ordinal($column + 1);
            } else {
                $sort_column = $sort_columns[$column] ?? throw new HttpBadRequestException('Invalid DataTables sort column.');
            }

            $orders[] = DB::order($sort_column, $direction);
        }

        foreach ($default_sort as $sort_column) {
            $orders[] = $sort_column instanceof ColumnOrderClause ? $sort_column : DB::ascending($sort_column);
        }

        if ($orders !== []) {
            $query = $query->orderBy(...$orders);
        }

        // Paginating
        if ($request->length > 0) {
            $recordsFiltered = $query->count();

            $data = $query->offset($request->start)->limit($request->length)->get();
        } else {
            $data = $query->get();

            $recordsFiltered = count($data);
        }

        $data = array_map($callback, $data);

        return response([
            'draw'            => $request->draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
        ]);
    }
}
