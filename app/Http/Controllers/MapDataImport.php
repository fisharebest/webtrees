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

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Exceptions\FileUploadException;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\MapDataService;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Collection\Collection;
use League\Flysystem\FilesystemException;
use League\Flysystem\StorageAttributes;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

use function array_filter;
use function array_reverse;
use function array_slice;
use function count;
use function fclose;
use function fgetcsv;
use function implode;
use function is_numeric;
use function json_decode;
use function pathinfo;
use function redirect;
use function rewind;
use function route;
use function str_contains;
use function stream_get_contents;
use function strtr;

use const JSON_THROW_ON_ERROR;
use const PATHINFO_BASENAME;
use const PATHINFO_EXTENSION;
use const UPLOAD_ERR_NO_FILE;
use const UPLOAD_ERR_OK;

final class MapDataImport
{
    use ViewResponseTrait;

    public function __construct(
        private Validate $validate,
    ) {
    }

    public function get(): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse('admin/map-import-form', [
            'folder' => Registry::filesystem()->dataName() . MapDataService::PLACES_FOLDER,
            'title'  => I18N::translate('Import geographic data'),
            'files'  => $this->serverFiles(),
        ]);
    }

    public function post(
        ServerRequestInterface $request,
        string $source,
        string $options,
        string $server_file = '',
    ): ResponseInterface {
        $this->validate->inArray($source, ['client', 'server'], 'source');
        $this->validate->inArray($options, ['add', 'addupdate', 'update'], 'options');

        $places = [];
        $url    = route(MapDataList::class, ['parent_id' => 0]);

        if ($source === 'client') {
            $client_file = $request->getUploadedFiles()['client_file'] ?? null;

            if ($client_file !== null && !$client_file instanceof UploadedFileInterface) {
                throw new HttpBadRequestException();
            }

            if ($client_file === null || $client_file->getError() === UPLOAD_ERR_NO_FILE) {
                FlashMessages::addMessage(I18N::translate('No file was received.'), 'danger');

                return redirect(route(self::class));
            }

            if ($client_file->getError() !== UPLOAD_ERR_OK) {
                throw new FileUploadException($client_file);
            }

            $fp = $client_file->getStream()->detach();
        } else {
            if ($server_file === '') {
                FlashMessages::addMessage(I18N::translate('No file was received.'), 'danger');

                return redirect(route(self::class));
            }

            $this->validate->inArray($server_file, $this->serverFiles()->array(), 'server_file');
            $fp = Registry::filesystem()->data()->readStream(MapDataService::PLACES_FOLDER . $server_file);
        }

        if ($fp === null) {
            return redirect(route(self::class));
        }

        $string = stream_get_contents($fp);

        // Check the file type
        if (str_contains($string, 'FeatureCollection')) {
            $input_array = json_decode($string, false, 512, JSON_THROW_ON_ERROR);

            foreach ($input_array->features as $feature) {
                $places[] = [
                    'latitude'  => $feature->geometry->coordinates[1],
                    'longitude' => $feature->geometry->coordinates[0],
                    'name'      => $feature->properties->name,
                ];
            }
        } else {
            rewind($fp);
            while (($row = fgetcsv(stream: $fp, separator: MapDataService::CSV_SEPARATOR, escape: '\\')) !== false) {
                // Skip the header
                if (!is_numeric($row[0])) {
                    continue;
                }

                $level = (int) $row[0];
                $count = count($row);
                $name  = implode(Gedcom::PLACE_SEPARATOR, array_reverse(array_slice($row, 1, 1 + $level)));

                $places[] = [
                    'latitude'  => (float) strtr($row[$count - 3], ['N' => '', 'S' => '-', ',' => '.']),
                    'longitude' => (float) strtr($row[$count - 4], ['E' => '', 'W' => '-', ',' => '.']),
                    'name'      => $name
                ];
            }
        }

        fclose($fp);

        $added   = 0;
        $updated = 0;

        // Remove places with 0,0 coordinates at lower levels.
        $callback = static fn (array $place): bool => !str_contains($place['name'], ',') || $place['longitude'] !== 0.0 || $place['latitude'] !== 0.0;

        $places = array_filter($places, $callback);

        foreach ($places as $place) {
            $location = new PlaceLocation($place['name']);
            $exists   = $location->exists();

            // Only update existing records
            if ($options === 'update' && !$exists) {
                continue;
            }

            // Only add new records
            if ($options === 'add' && $exists) {
                continue;
            }

            if (!$exists) {
                $added++;
            }

            $updated += DB::query(table: 'place_location')
                ->whereEqual('id', $location->id())
                ->update([
                    'latitude'  => $place['latitude'],
                    'longitude' => $place['longitude'],
                ]);
        }

        FlashMessages::addMessage(
            I18N::translate('locations updated: %s, locations added: %s', I18N::number($updated), I18N::number($added)),
            'info'
        );

        return redirect($url);
    }

    /** @return Collection<string> */
    private function serverFiles(): Collection
    {
        try {
            $files = Registry::filesystem()->data()->listContents(MapDataService::PLACES_FOLDER)
                ->filter(static function (StorageAttributes $attributes): bool {
                    $extension = pathinfo($attributes->path(), PATHINFO_EXTENSION);

                    return $attributes->isFile() && ($extension === 'csv' || $extension === 'geojson');
                })
                ->map(static fn (StorageAttributes $attributes): string => pathinfo($attributes->path(), PATHINFO_BASENAME))
                ->toArray();
        } catch (FilesystemException) {
            $files = [];
        }

        return (new Collection($files))->sort();
    }
}
