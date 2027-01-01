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

use Fisharebest\Database\Driver;
use League\Flysystem\WhitespacePathNormalizer;

use function dirname;

final class DataFolderService
{
    public function __construct(
        private TreeService $tree_service,
        private WhitespacePathNormalizer $normalizer,
    ) {
    }

    /** @return list<string> */
    public function protectedPaths(Driver $dbtype, string $dbname): array
    {
        $paths = ['.htaccess', '.gitignore', 'index.php', 'config.ini.php'];

        foreach ($this->tree_service->all() as $tree) {
            $paths[] = $tree->mediaFolder();
        }

        if ($dbtype === Driver::SQLite) {
            $paths[] = $dbname . '.sqlite';
        }

        // Deleting a parent directory would also remove its protected contents.
        $protected = [];
        foreach ($paths as $path) {
            $path = $this->normalizer->normalizePath($path);

            while ($path !== '' && $path !== '.') {
                $protected[] = $path;
                $path        = dirname($path);
            }
        }

        return $protected;
    }
}
