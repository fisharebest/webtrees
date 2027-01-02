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

use Fisharebest\Webtrees\Exceptions\FileUploadException;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Log;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Validate;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToWriteFile;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

use function e;
use function in_array;
use function is_array;
use function pathinfo;
use function redirect;
use function route;
use function str_replace;
use function strtolower;
use function strpbrk;
use function trim;

use const PATHINFO_EXTENSION;
use const UPLOAD_ERR_NO_FILE;
use const UPLOAD_ERR_OK;

final class UploadMedia
{
    use ViewResponseTrait;

    // How many files to upload on one form.
    private const int MAX_UPLOAD_FILES = 10;

    public function __construct(
        private MediaFileService $media_file_service,
        private Validate $validate,
    ) {
    }

    public function get(): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $data_filesystem = Registry::filesystem()->data();
        $media_folders   = $this->media_file_service->allMediaFolders($data_filesystem);
        $max_upload_size = $this->media_file_service->maxUploadFilesize();
        $title           = I18N::translate('Upload media files');

        return $this->viewResponse('admin/media-upload', [
            'max_upload_files' => self::MAX_UPLOAD_FILES,
            'max_upload_size'  => $max_upload_size,
            'media_folders'    => $media_folders,
            'title'            => $title,
        ]);
    }

    /**
     * @param array<mixed> $folders
     * @param array<mixed> $filenames
     */
    public function post(ServerRequestInterface $request, array $folders, array $filenames): ResponseInterface
    {
        $this->validate->stringArray($folders, 'folders');
        $this->validate->stringArray($filenames, 'filenames');

        $files = $request->getUploadedFiles()['files'] ?? [];
        if (!is_array($files)) {
            throw new HttpBadRequestException();
        }

        foreach ($files as $key => $uploaded_file) {
            if (!$uploaded_file instanceof UploadedFileInterface || !isset($folders[$key], $filenames[$key])) {
                throw new HttpBadRequestException();
            }
        }

        $data_filesystem = Registry::filesystem()->data();
        $all_folders     = $this->media_file_service->allMediaFolders($data_filesystem);

        foreach ($files as $key => $uploaded_file) {
            if ($uploaded_file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($uploaded_file->getError() !== UPLOAD_ERR_OK) {
                throw new FileUploadException($uploaded_file);
            }

            $folder   = $folders[$key];
            $filename = $filenames[$key];

            // If no filename specified, use the original filename.
            if ($filename === '') {
                $filename = $uploaded_file->getClientFilename();
            }

            // Validate the folder
            if (!$all_folders->contains($folder)) {
                break;
            }

            // Validate the filename.
            $filename = str_replace('\\', '/', $filename);
            $filename = trim($filename, '/');

            $tmp = strpbrk($filename, MediaFileService::BLOCKED_CHARACTERS);

            if ($tmp !== false) {
                $message = I18N::translate('Filenames are not allowed to contain the character “%s”.', $tmp[0]);
                FlashMessages::addMessage($message);
                continue;
            }

            $extension = pathinfo($filename, PATHINFO_EXTENSION);

            if (in_array(strtolower($extension), MediaFileService::BLOCKED_EXTENSIONS, true)) {
                $message = I18N::translate('Filenames are not allowed to have the extension “%s”.', $extension);
                FlashMessages::addMessage($message);
                continue;
            }

            $path = $folder . $filename;

            try {
                $file_exists = $data_filesystem->fileExists($path);
            } catch (FilesystemException | UnableToCheckFileExistence) {
                $file_exists = false;
            }

            if ($file_exists) {
                FlashMessages::addMessage(I18N::translate('The file “%s” already exists. Use another filename.', $path, 'error'));
                continue;
            }

            // Now copy the file to the correct location.
            try {
                $data_filesystem->writeStream($path, $uploaded_file->getStream()->detach());
                FlashMessages::addMessage(I18N::translate('The file “%s” has been uploaded.', Html::filename($path)), 'success');
                Log::addMediaLog('Media file ' . $path . ' uploaded');
            } catch (FilesystemException | UnableToWriteFile $ex) {
                FlashMessages::addMessage(I18N::translate('There was an error uploading your file.') . '<br>' . e($ex->getMessage()), 'danger');
            }
        }

        return redirect(route(self::class));
    }
}
