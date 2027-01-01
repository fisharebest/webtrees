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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function redirect;
use function route;

final class ManageMedia
{
    use ViewResponseTrait;

    public const array FILES = ['local', 'external', 'unused'];
    public const array SUBFOLDERS = ['include', 'exclude'];

    public function __construct(
        private MediaFileService $media_file_service,
        private Validate $validate,
    ) {
    }

    public function get(
        string $files = 'local',
        string|null $media_folder = null,
        string $subfolders = 'exclude',
    ): ResponseInterface {
        $this->layout = 'layouts/administration';

        $media_folders = $this->validateFilters($files, $media_folder, $subfolders);
        $media_types   = Registry::elementFactory()->make('OBJE:FILE:FORM:TYPE')->values();

        $title = I18N::translate('Manage media');

        return $this->viewResponse('admin/media', [
            'data_folder'   => Registry::filesystem()->dataName(),
            'files'         => $files,
            'media_folder'  => $media_folder ?? $media_folders->first() ?? '',
            'media_folders' => $media_folders,
            'media_types'   => $media_types,
            'subfolders'    => $subfolders,
            'title'         => $title,
        ]);
    }

    public function post(string $files, string $media_folder, string $subfolders): ResponseInterface
    {
        $this->validateFilters($files, $media_folder, $subfolders);

        return redirect(route(self::class, [
            'files'        => $files,
            'media_folder' => $media_folder,
            'subfolders'   => $subfolders,
        ]));
    }

    /** @return Collection<string> */
    private function validateFilters(string $files, string|null $media_folder, string $subfolders): Collection
    {
        $this->validate->inArray($files, self::FILES, 'files');
        $this->validate->inArray($subfolders, self::SUBFOLDERS, 'subfolders');

        $media_folders = $this->media_file_service->allMediaFolders(Registry::filesystem()->data());
        if ($media_folder !== null) {
            $this->validate->inArray($media_folder, $media_folders->array(), 'media_folder');
        }

        return $media_folders;
    }
}
