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

use Fisharebest\Database\Schema\Table;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Schema\WebtreesSchema;
use Psr\Http\Message\ResponseInterface;

use function array_sum;

final class DatabaseInformation
{
    use ViewResponseTrait;

    public function __construct(
        private readonly WebtreesSchema $webtrees_schema,
    ) {
    }

    public function get(): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $tables            = [];
        $row_counts        = [];
        $table_index_bytes = [];
        $table_data_bytes  = [];
        $table_total_bytes = [];

        $latest_table_names = array_map(
            static fn (Table $table): string => $table->getName(),
            $this->webtrees_schema->latestVersion()->getTables()
        );

        foreach (DB::introspect()->getTables() as $table) {
            $table_name                     = $table->getName();
            $row_counts[$table_name]        = DB::information()->estimatedRowCount($table_name);
            $tables[$table_name]            = in_array($table_name, $latest_table_names, true);
            $table_index_bytes[$table_name] = DB::information()->tableIndexBytes($table_name);
            $table_data_bytes[$table_name]  = DB::information()->tableDataBytes($table_name);
            $table_total_bytes[$table_name] = DB::information()->tableTotalBytes($table_name);
        }

        // Some drivers (e.g. Firebird) cannot report per-table sizes, so only add up what was reported.
        $all_index_bytes = DB::information()->allIndexBytes() ?? $this->sumOrNull($table_index_bytes);
        $all_data_bytes  = DB::information()->allDataBytes() ?? $this->sumOrNull($table_data_bytes);
        $all_total_bytes = DB::information()->allTotalBytes() ?? $this->sumOrNull($table_total_bytes) ?? DB::information()->totalBytes();

        return $this->viewResponse('admin/database-information', [
            'title'             => I18N::translate('Database information'),
            'tables'            => $tables,
            'row_counts'        => $row_counts,
            'table_data_bytes'  => $table_data_bytes,
            'table_index_bytes' => $table_index_bytes,
            'table_total_bytes' => $table_total_bytes,
            'all_data_bytes'    => $all_data_bytes,
            'all_index_bytes'   => $all_index_bytes,
            'all_total_bytes'   => $all_total_bytes,
            'driver'            => DB::connection()->driver(),
            'prefix'            => DB::connection()->prefix(),
            'formatter'         => $this->formatter(...),
            'version_string'    => DB::information()->versionString(),
        ]);
    }

    /**
     * @param array<array-key,int|null> $values
     */
    private function sumOrNull(array $values): int|null
    {
        return in_array(null, $values, true) ? null : array_sum($values);
    }

    private function formatter(int|null $bytes): string
    {
        if ($bytes === null) {
            return '';
        }

        if ($bytes < 1024) {
            return I18N::number($bytes) . '&nbsp;B';
        }

        if ($bytes < 1024 * 1024) {
            return I18N::number($bytes / 1024, 1) . '&nbsp;KB';
        }

        if ($bytes < 1024 * 1024 * 1024) {
            return I18N::number($bytes / 1024 / 1024, 1) . '&nbsp;MB';
        }

        return I18N::number($bytes / 1024 / 1024 / 1024, 1) . '&nbsp;GB';
    }
}
