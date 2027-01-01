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

use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\DatatablesRequest;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Mime;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Validate;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use Psr\Http\Message\ResponseInterface;
use Throwable;

use function addcslashes;
use function assert;
use function e;
use function getimagesizefromstring;
use function intdiv;
use function route;
use function str_starts_with;
use function strlen;
use function substr;
use function view;

final class ManageMediaData
{
    private DatatablesService $datatables_service;

    private LinkedRecordService $linked_record_service;

    private MediaFileService $media_file_service;

    private TreeService $tree_service;

    public function __construct(
        DatatablesService $datatables_service,
        LinkedRecordService $linked_record_service,
        MediaFileService $media_file_service,
        TreeService $tree_service
    ) {
        $this->datatables_service    = $datatables_service;
        $this->linked_record_service = $linked_record_service;
        $this->media_file_service    = $media_file_service;
        $this->tree_service          = $tree_service;
    }

    /**
     * @param array<mixed> $search
     * @param array<mixed> $order
     */
    public function post(
        string $files,
        string $media_folder,
        string $subfolders,
        int $draw = 0,
        int $start = 0,
        int $length = -1,
        array $search = [],
        array $order = [],
    ): ResponseInterface {
        $request         = new DatatablesRequest($draw, $start, $length, $search, $order);
        $data_filesystem = Registry::filesystem()->data();
        $media_folders   = $this->media_file_service->allMediaFolders($data_filesystem)->array();

        $validate = new Validate();
        $validate->inArray($files, ManageMedia::FILES, 'files');
        $validate->inArray($media_folder, $media_folders, 'media_folder');
        $validate->inArray($subfolders, ManageMedia::SUBFOLDERS, 'subfolders');

        $search_columns = ['multimedia_file_refn', 'descriptive_title'];

        $sort_columns = [
            0 => 'multimedia_file_refn',
            2 => DB::concat(DB::column('descriptive_title'), DB::column('multimedia_file_refn')),
        ];

        // Convert a row from the database into a row for datatables
        $callback = function (object $row): array {
            $tree  = $this->tree_service->find((int) $row->m_file);
            $media = Registry::mediaFactory()->make($row->m_id, $tree, $row->m_gedcom);
            assert($media instanceof Media);

            $is_http  = str_starts_with($row->multimedia_file_refn, 'http://');
            $is_https = str_starts_with($row->multimedia_file_refn, 'https://');

            if ($is_http || $is_https) {
                return [
                    '<a href="' . e($row->multimedia_file_refn) . '">' . e($row->multimedia_file_refn) . '</a>',
                    view('icons/mime', ['type' => Mime::DEFAULT_TYPE]),
                    $this->mediaObjectInfo($media),
                ];
            }

            try {
                $path = $row->media_folder . $row->multimedia_file_refn;

                try {
                    $mime_type = Registry::filesystem()->data()->mimeType($path);
                } catch (UnableToRetrieveMetadata) {
                    $mime_type = Mime::DEFAULT_TYPE;
                }

                if (str_starts_with($mime_type, 'image/')) {
                    $url = route(AdminMediaFileThumbnail::class, ['path' => $path]);
                    $img = '<img draggable="false" src="' . e($url) . '">';
                } else {
                    $img = view('icons/mime', ['type' => $mime_type]);
                }

                $url = route(AdminMediaFileDownload::class, ['path' => $path]);
                $img = '<a href="' . e($url) . '" draggable="false" data-wt-gallery="1" data-wt-gallery-title="' . e($row->multimedia_file_refn) . '">' . $img . '</a>';
            } catch (UnableToReadFile) {
                $url = route(AdminMediaFileThumbnail::class, ['path' => $path]);
                $img = '<img draggable="false" src="' . e($url) . '">';
            }

            return [
                e($row->multimedia_file_refn),
                $img,
                $this->mediaObjectInfo($media),
            ];
        };

        switch ($files) {
            case 'local':
                $escaped_folder = addcslashes($media_folder, '\\%_');
                $query = DB::query()
                    ->select('media.*', 'multimedia_file_refn', 'descriptive_title', 'media_folder')
                    ->from('media_file')
                    ->join('media', ['media.m_file' => 'media_file.m_file', 'media.m_id' => 'media_file.m_id'])
                    ->join('gedcom', ['gedcom.gedcom_id' => 'media.m_file'])
                    ->whereNotLike('multimedia_file_refn', 'http://%')
                    ->whereNotLike('multimedia_file_refn', 'https://%')
                    ->whereLike(DB::concat(DB::column('media_folder'), DB::column('multimedia_file_refn')), $escaped_folder . '%');

                if ($subfolders === 'exclude') {
                    $query = $query->whereNotLike(DB::concat(DB::column('media_folder'), DB::column('multimedia_file_refn')), $escaped_folder . '%/%');
                }

                return $this->datatables_service->handleQuery(
                    $request,
                    $query,
                    $search_columns,
                    $sort_columns,
                    $callback,
                    [DB::ordinal(1)],
                );

            case 'external':
                $query = DB::query()
                    ->select(
                        'media.*',
                        'multimedia_file_refn',
                        'descriptive_title',
                        DB::alias(DB::value(''), 'media_folder'),
                    )
                    ->from('media_file')
                    ->join('media', ['media.m_file' => 'media_file.m_file', 'media.m_id' => 'media_file.m_id'])
                    ->whereNested(static fn (QueryBuilder $query): QueryBuilder => $query
                        ->whereLike('multimedia_file_refn', 'http://%')
                        ->orWhereLike('multimedia_file_refn', 'https://%'));

                return $this->datatables_service->handleQuery(
                    $request,
                    $query,
                    $search_columns,
                    $sort_columns,
                    $callback,
                    [DB::ordinal(1)],
                );

            case 'unused':
                // Which trees use which media folder?
                $media_trees = DB::query()
                    ->select('gedcom_name', 'title', 'media_folder')
                    ->from('gedcom')
                    ->whereGreaterThan('gedcom_id', 0)
                    ->orderBy(DB::ascending('gedcom_name'))
                    ->get();

                $disk_files = $this->media_file_service->allFilesOnDisk($data_filesystem, $media_folder, $subfolders === 'include');
                $db_files   = $this->media_file_service->allFilesInDatabase($media_folder, $subfolders === 'include');

                // All unused files
                $unused_files = $disk_files->diff($db_files)
                    ->map(static fn (string $file): array => (array) $file);

                $search_columns = [0];
                $sort_columns   = [0 => 0];

                $callback = function (array $row) use ($data_filesystem, $media_trees): array {
                    try {
                        $mime_type = $data_filesystem->mimeType($row[0]) !== '' ? $data_filesystem->mimeType($row[0]) : Mime::DEFAULT_TYPE;
                    } catch (FilesystemException | UnableToRetrieveMetadata) {
                        $mime_type = Mime::DEFAULT_TYPE;
                    }

                    if (str_starts_with($mime_type, 'image/')) {
                        $url = route(AdminMediaFileThumbnail::class, ['path' => $row[0]]);
                        $img = '<img draggable="false" src="' . e($url) . '">';
                    } else {
                        $img = view('icons/mime', ['type' => $mime_type]);
                    }

                    $url = route(AdminMediaFileDownload::class, ['path' => $row[0]]);
                    $img = '<a href="' . e($url) . '" draggable="false" data-wt-gallery="1" data-wt-gallery-title="' . e($row[0]) . '">' . $img . '</a>';

                    // Each tree stores the filename relative to its own media folder.
                    $tree_files = [];
                    foreach ($media_trees as $media_tree) {
                        if (str_starts_with($row[0], $media_tree->media_folder)) {
                            $tree_files[$media_tree->gedcom_name] = [
                                'file'  => substr($row[0], strlen($media_tree->media_folder)),
                                'title' => $media_tree->title,
                            ];
                        }
                    }

                    $delete_button = '<button type="button" class="btn btn-outline-danger" data-wt-confirm="' . I18N::translate('Are you sure you want to delete “%s”?', e($row[0])) . '" data-wt-post-url="' . e(route(DeletePath::class, [
                            'path' => $row[0],
                        ])) . '">' . view('icons/delete') . ' ' . I18N::translate('delete') . '</button>';

                    return [
                        $this->mediaFileInfo($data_filesystem, $row[0]) . $delete_button,
                        $img,
                        view('admin/media-create', ['tree_files' => $tree_files]),
                    ];
                };

                return $this->datatables_service->handleCollection($request, $unused_files, $search_columns, $sort_columns, $callback);

            default:
                throw new HttpNotFoundException();
        }
    }

    /**
     * Generate some useful information and links about a media object.
     *
     * @return string HTML
     */
    private function mediaObjectInfo(Media $media): string
    {
        $element = Registry::elementFactory()->make('NOTE:CONC');
        $html    = '<a href="' . e($media->url()) . '" title="' . e($media->tree()->title()) . '">' . $media->fullName() . '</a>';

        if ($this->tree_service->all()->count() > 1) {
            $html .= ' — ' . e($media->tree()->title());
        }

        $html .= $element->value($media->getNote(), $media->tree());

        $linked = [];

        foreach ($this->linked_record_service->allLinkedRecords($media) as $record) {
            $linked[] = view('icons/record', ['record' => $record]) . ' <a href="' . e($record->url()) . '">' . $record->fullName() . '</a>';
        }

        if ($linked !== []) {
            $html .= '<ul class="list-unstyled">';
            foreach ($linked as $link) {
                $html .= '<li>' . $link . '</li>';
            }
            $html .= '</ul>';
        } else {
            $html .= '<div class="alert alert-danger">' . I18N::translate('There are no links to this media object.') . '</div>';
        }

        return $html;
    }

    /**
     * Generate some useful information and links about a media file.
     */
    private function mediaFileInfo(FilesystemOperator $data_filesystem, string $file): string
    {
        $html = '<dl>';
        $html .= '<dt>' . I18N::translate('Filename') . '</dt>';
        $html .= '<dd>' . e($file) . '</dd>';

        try {
            $file_exists = $data_filesystem->fileExists($file);
        } catch (FilesystemException | UnableToCheckFileExistence) {
            $file_exists = false;
        }

        if ($file_exists) {
            try {
                $size = $data_filesystem->fileSize($file);
            } catch (FilesystemException | UnableToRetrieveMetadata) {
                $size = 0;
            }
            $size = intdiv($size + 1023, 1024); // Round up to next KB
            /* I18N: size of file in KB */
            $size = I18N::translate('%s KB', I18N::number($size));
            $html .= '<dt>' . I18N::translate('File size') . '</dt>';
            $html .= '<dd>' . $size . '</dd>';

            try {
                // This will work for local filesystems.  For remote filesystems, we will
                // need to copy the file locally to work out the image size.
                $imgsize = getimagesizefromstring($data_filesystem->read($file));
                $html .= '<dt>' . I18N::translate('Image dimensions') . '</dt>';
                /* I18N: image dimensions, width × height */
                $html .= '<dd>' . I18N::translate('%1$s × %2$s pixels', I18N::number($imgsize[0]), I18N::number($imgsize[1])) . '</dd>';
            } catch (Throwable) {
                // Not an image, or not a valid image?
            }
        }

        $html .= '</dl>';

        return $html;
    }
}
