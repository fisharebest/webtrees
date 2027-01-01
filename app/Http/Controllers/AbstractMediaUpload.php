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

use Fisharebest\Webtrees\Enums\MediaFileLocation;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

use function str_contains;

abstract class AbstractMediaUpload
{
    public function __construct(
        protected MediaFileService $media_file_service,
        protected PendingChangesService $pending_changes_service,
    ) {
    }

    protected function mediaFile(
        ServerRequestInterface $request,
        Tree $tree,
        MediaFileLocation $file_location,
        string|null $remote,
        string|null $unused,
        string|null $folder,
        string|null $new_file,
        bool|null $auto,
    ): string {
        if ($file_location === MediaFileLocation::Url) {
            if ($remote === null) {
                throw new HttpBadRequestException();
            }

            return str_contains($remote, '://') ? $remote : '';
        }

        if ($file_location === MediaFileLocation::Unused) {
            if ($unused === null) {
                throw new HttpBadRequestException();
            }

            return $tree->mediaFilesystem()->fileExists($unused) ? $unused : '';
        }

        $file = $request->getUploadedFiles()['file'] ?? null;
        if ($folder === null || $new_file === null || $auto === null || ($file !== null && !$file instanceof UploadedFileInterface)) {
            throw new HttpBadRequestException();
        }

        return $this->media_file_service->uploadFile($tree, $file, $folder, $new_file, $auto);
    }
}
