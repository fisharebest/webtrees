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
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\AdminService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileInterface;

use function basename;
use function e;
use function redirect;
use function route;

use const UPLOAD_ERR_NO_FILE;
use const UPLOAD_ERR_OK;

final class ImportGedcom
{
    use ViewResponseTrait;

    public function __construct(
        private AdminService $admin_service,
        private StreamFactoryInterface $stream_factory,
        private TreeService $tree_service,
        private Validate $validate,
    ) {
    }

    public function get(Tree $tree): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $data_filesystem = Registry::filesystem()->data();
        $data_folder     = Registry::filesystem()->dataName();

        $default_gedcom_file = $tree->gedcomFilename();
        $gedcom_media_path   = $tree->getPreference('GEDCOM_MEDIA_PATH');
        $gedcom_files        = $this->admin_service->gedcomFiles($data_filesystem);

        $title = I18N::translate('Import a GEDCOM file') . ' — ' . e($tree->title());

        return $this->viewResponse('admin/trees-import', [
            'data_folder'         => $data_folder,
            'default_gedcom_file' => $default_gedcom_file,
            'gedcom_files'        => $gedcom_files,
            'gedcom_media_path'   => $gedcom_media_path,
            'title'               => $title,
            'tree'                => $tree,
        ]);
    }

    public function post(
        ServerRequestInterface $request,
        Tree $tree,
        string $source,
        string $encoding,
        string $gedcom_media_path,
        bool $keep_media = false,
        string $server_file = '',
    ): ResponseInterface {
        $this->validate->inArray($source, ['client', 'server'], 'source');
        $this->validate->inArrayKeys($encoding, ['' => ''] + Registry::encodingFactory()->list(), 'encoding');

        if ($source === 'client') {
            $client_file = $request->getUploadedFiles()['client_file'] ?? null;

            if ($client_file !== null && !$client_file instanceof UploadedFileInterface) {
                throw new HttpBadRequestException();
            }

            if ($client_file === null || $client_file->getError() === UPLOAD_ERR_NO_FILE) {
                FlashMessages::addMessage(I18N::translate('No GEDCOM file was received.'), 'danger');

                return redirect(route(self::class, ['tree' => $tree]));
            }

            if ($client_file->getError() !== UPLOAD_ERR_OK) {
                throw new FileUploadException($client_file);
            }

            $filename = basename($client_file->getClientFilename() ?? $tree->gedcomFilename());
            $stream   = $client_file->getStream();
        } else {
            if ($server_file === '') {
                FlashMessages::addMessage(I18N::translate('No GEDCOM file was received.'), 'danger');

                return redirect(route(self::class, ['tree' => $tree]));
            }

            $filesystem = Registry::filesystem()->data();
            $this->validate->inArray($server_file, $this->admin_service->gedcomFiles($filesystem)->array(), 'server_file');

            $filename = $server_file;
            $stream   = $this->stream_factory->createStreamFromResource($filesystem->readStream($server_file));
        }

        $tree->setPreference('keep_media', $keep_media ? '1' : '0');
        $tree->setPreference('GEDCOM_MEDIA_PATH', $gedcom_media_path);
        $this->tree_service->importGedcomFile($tree, $stream, $filename, $encoding);

        return redirect(route(ManageTrees::class, ['tree' => $tree]));
    }
}
