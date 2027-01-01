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
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\DataFolderService;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\WhitespacePathNormalizer;
use Psr\Http\Message\ResponseInterface;

use function e;
use function in_array;
use function response;
use function str_ends_with;

final class DeletePath
{
    public function __construct(
        private DataFolderService $data_folder_service,
        private WhitespacePathNormalizer $whitespace_path_normalizer,
    ) {
    }

    public function post(string $path, string $dbname, Driver $dbtype = Driver::MySQL): ResponseInterface
    {
        $data_filesystem = Registry::filesystem()->data();

        $normalized_path = $this->whitespace_path_normalizer->normalizePath($path);

        if ($normalized_path === '' || in_array($normalized_path, $this->data_folder_service->protectedPaths($dbtype, $dbname), true)) {
            FlashMessages::addMessage(I18N::translate('The file “%s” could not be deleted.', e($path)), 'danger');
            return response();
        }

        // The request adds a slash to folders, so we know which delete function to use.
        if (str_ends_with($path, '/')) {
            try {
                $data_filesystem->deleteDirectory($normalized_path);
                FlashMessages::addMessage(I18N::translate('The folder “%s” has been deleted.', e($path)), 'success');
            } catch (FilesystemException | UnableToDeleteDirectory) {
                FlashMessages::addMessage(I18N::translate('The folder “%s” could not be deleted.', e($path)), 'danger');
            }
        } else {
            try {
                $data_filesystem->delete($normalized_path);
                FlashMessages::addMessage(I18N::translate('The file “%s” has been deleted.', e($path)), 'success');
            } catch (FilesystemException | UnableToDeleteFile) {
                FlashMessages::addMessage(I18N::translate('The file “%s” could not be deleted.', e($path)), 'danger');
            }
        }

        return response();
    }
}
