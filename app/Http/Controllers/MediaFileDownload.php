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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Exceptions\ImageException;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function addcslashes;
use function basename;
use function redirect;
use function response;

final class MediaFileDownload
{
    public function __construct(
        private UserInterface $user,
        private Validate $validate,
    ) {
    }

    public function get(Tree $tree, Media $xref, string $fact_id, string $disposition): ResponseInterface
    {
        $this->validate->inArray($disposition, ['inline', 'attachment'], 'disposition');

        foreach ($xref->mediaFiles() as $media_file) {
            if ($media_file->factId() === $fact_id) {
                if ($media_file->isExternal()) {
                    return redirect($media_file->filename());
                }

                $watermark = $media_file->isImage() && Auth::needsWatermark($tree, $this->user);
                $mime_type = $media_file->mimeType();
                $data      = Registry::imageFactory()->mediaFileContents($media_file, $watermark);

                $response = response($data)
                    ->withHeader('content-type', $mime_type)
                    ->withHeader('content-security-policy', 'default-src none');

                if ($disposition === 'attachment') {
                    $filename = addcslashes(basename($media_file->filename()), '"');
                    $response = $response->withHeader('content-disposition', 'attachment; filename="' . $filename . '"');
                }

                return $response->withHeader('cache-control', 'public,max-age=31536000');
            }
        }

        throw new ImageException(
            status_code: HttpStatusCode::NotFound,
            filename: $xref->xref(),
            error: 'File not found',
        );
    }
}
