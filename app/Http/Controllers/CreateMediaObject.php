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

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Enums\MediaFileLocation;
use Fisharebest\Webtrees\Enums\Restriction;
use Fisharebest\Webtrees\Exceptions\FileUploadException;
use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function response;
use function view;

final class CreateMediaObject extends AbstractMediaUpload
{
    public function get(Tree $tree): ResponseInterface
    {
        $max_upload_size = $this->media_file_service->maxUploadFilesize();
        $media_types     = Registry::elementFactory()->make('OBJE:FILE:FORM:TYPE')->values();
        $unused_files    = $this->media_file_service->unusedFiles($tree);

        return response(view('modals/create-media-object', [
            'max_upload_size' => $max_upload_size,
            'media_types'     => $media_types,
            'tree'            => $tree,
            'unused_files'    => $unused_files,
        ]));
    }

    public function post(
        ServerRequestInterface $request,
        Tree $tree,
        string $note,
        string $title,
        string $type,
        Restriction $restriction,
        MediaFileLocation $file_location,
        string|null $remote = null,
        string|null $unused = null,
        string|null $folder = null,
        string|null $new_file = null,
        bool|null $auto = null,
    ): ResponseInterface {
        $note  = Registry::elementFactory()->make('OBJE:NOTE')->canonical($note);
        $type  = Registry::elementFactory()->make('OBJE:FILE:FORM:TYPE')->canonical($type);
        $title = Registry::elementFactory()->make('OBJE:FILE:TITL')->canonical($title);

        try {
            $file = $this->mediaFile($request, $tree, $file_location, $remote, $unused, $folder, $new_file, $auto);
        } catch (FileUploadException $exception) {
            return response([
                'html' => view('components/alert-danger', [
                    'alert' => $exception->getMessage(),
                ]),
            ]);
        }

        if ($file === '') {
            return response(['error_message' => I18N::translate('There was an error uploading your file.')], HttpStatusCode::NotAcceptable);
        }

        $gedcom = "0 @@ OBJE\n" . $this->media_file_service->createMediaFileGedcom($file, $type, $title, $note);

        if ($restriction !== Restriction::Undefined) {
            $gedcom .= "\n1 RESN " . $restriction->value;
        }

        $record = $tree->createMediaObject($gedcom);

        // Accept the new record to keep the filesystem synchronized with the genealogy.
        $this->pending_changes_service->acceptRecord($record);

        return response([
            'option' => Html::tomSelectOption('@' . $record->xref() . '@', view('selects/media', ['media' => $record])),
            'html'   => view('modals/record-created', [
                'title' => I18N::translate('The media object has been created'),
                'name'  => $record->fullName(),
                'url'   => $record->url(),
            ]),
        ]);
    }
}
