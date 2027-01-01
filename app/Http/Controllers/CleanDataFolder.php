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

use Fisharebest\Database\Driver;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\DataFolderService;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemReader;
use League\Flysystem\StorageAttributes;
use Psr\Http\Message\ResponseInterface;

final class CleanDataFolder
{
    use ViewResponseTrait;

    public function __construct(
        private DataFolderService $data_folder_service,
    ) {
    }

    public function get(string $dbname, Driver $dbtype = Driver::MySQL): ResponseInterface
    {
        $data_filesystem = Registry::filesystem()->data();

        $this->layout = 'layouts/administration';

        // List the top-level contents of the data folder
        try {
            $entries = $data_filesystem->listContents('', FilesystemReader::LIST_SHALLOW)
                ->map(static function (StorageAttributes $attributes): string {
                    if ($attributes->isDir()) {
                        return $attributes->path() . '/';
                    }

                    return $attributes->path();
                })
                ->toArray();
        } catch (FilesystemException) {
            $entries = [];
        }

        return $this->viewResponse('admin/clean-data', [
            'title'     => I18N::translate('Clean up data folder'),
            'entries'   => $entries,
            'protected' => $this->data_folder_service->protectedPaths($dbtype, $dbname),
        ]);
    }
}
