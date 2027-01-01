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
use Fisharebest\Webtrees\Enums\ImageOperation;
use Fisharebest\Webtrees\Exceptions\ImageException;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToRetrieveMetadata;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function hash_equals;
use function implode;
use function redirect;
use function response;

final class MediaFileThumbnail
{
    private const int THUMBNAIL_CACHE_TTL = 8640000;

    public function __construct(
        private UserInterface $user,
        private Validate $validate,
    ) {
    }

    public function get(
        ServerRequestInterface $request,
        Tree $tree,
        string $xref,
        string $fact_id,
        int|null $w = null,
        int|null $h = null,
        ImageOperation|null $fit = null,
        string $s = '',
    ): ResponseInterface {
        // Missing and private thumbnails need image responses rather than HTML errors.
        $this->validate->xref($xref, 'xref');
        $media = Registry::mediaFactory()->make($xref, $tree);

        if ($media === null) {
            throw new ImageException(
                status_code: HttpStatusCode::NotFound,
                filename: $xref,
                error: 'Not found',
            );
        }

        if (!$media->canShow()) {
            throw new ImageException(
                status_code: HttpStatusCode::Forbidden,
                filename: $xref,
                error: 'Access denied',
            );
        }

        foreach ($media->mediaFiles() as $media_file) {
            if ($media_file->factId() === $fact_id) {
                if ($media_file->isExternal()) {
                    return redirect($media_file->filename());
                }

                // Sign the resolved resize options along with all other URL parameters.
                $params = [
                    'tree'    => $tree->name(),
                    'xref'    => $xref,
                    'fact_id' => $fact_id,
                    'w'       => $w,
                    'h'       => $h,
                    'fit'     => $fit?->value,
                ] + $request->getQueryParams();
                unset($params['route']);

                if ($w === null || $h === null || $fit === null || !hash_equals($media_file->signature($params), $s)) {
                    throw new ImageException(
                        status_code: HttpStatusCode::Forbidden,
                        filename: $media_file->filename(),
                        error: 'Bad signature',
                    );
                }

                $add_watermark = Auth::needsWatermark($tree, $this->user);
                $path          = $media_file->filename();
                $filesystem    = $tree->mediaFilesystem();

                try {
                    $last_modified = $filesystem->lastModified(path: $path);
                } catch (FilesystemException | UnableToRetrieveMetadata) {
                    // If we can't get a timestamp, it might be a limitation of the filesystem,
                    // rather than a fatal error.  This is only used for cache-busting.
                    // If we can't actually read the file's contents, then we will throw a 404 later.
                    $last_modified = 0;
                }

                $cache_key = implode(':', [
                    $tree->name(),
                    $path,
                    (string) $last_modified,
                    (string) $w,
                    (string) $h,
                    $fit->value,
                    (string) $add_watermark,
                ]);

                $thumbnail = Registry::cache()->file()->remember(
                    key: $cache_key,
                    closure: fn (): string => Registry::imageFactory()->mediaFileThumbnail(
                        media_file: $media_file,
                        width: $w,
                        height: $h,
                        operation: $fit,
                        add_watermark: $add_watermark,
                    ),
                    ttl: self::THUMBNAIL_CACHE_TTL,
                );

                return response($thumbnail)
                    ->withHeader('content-type', $media_file->mimeType())
                    ->withHeader('content-security-policy', 'default-src none')
                    ->withHeader('cache-control', 'public,max-age=31536000');
            }
        }

        throw new ImageException(
            status_code: HttpStatusCode::NotFound,
            filename: $xref,
            error: 'No image',
        );
    }
}
