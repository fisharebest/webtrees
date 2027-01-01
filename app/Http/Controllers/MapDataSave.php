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
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function e;
use function mb_substr;
use function redirect;
use function round;

final class MapDataSave
{
    public function __construct(private Validate $validate)
    {
    }

    public function post(
        int|null $parent_id,
        int|null $place_id,
        float|null $new_place_lati,
        float|null $new_place_long,
        string $new_place_name,
        LocalUrl $url,
    ): ResponseInterface {
        $this->validate->notEmpty($new_place_name, 'new_place_name');
        if ($new_place_lati !== null) {
            $this->validate->between($new_place_lati, -90, 90, 'new_place_lati');
        }
        if ($new_place_long !== null) {
            $this->validate->between($new_place_long, -180, 180, 'new_place_long');
        }

        $name = mb_substr($new_place_name, 0, 120);

        if ($new_place_lati === null || $new_place_long === null) {
            $latitude  = null;
            $longitude = null;
        } else {
            // 5 decimal places (locate to within about 1 metre)
            $latitude  = round($new_place_lati, 5);
            $longitude = round($new_place_long, 5);

            // 0,0 is only allowed at the top level
            if ($parent_id !== null && $latitude === 0.0 && $longitude === 0.0) {
                $latitude  = null;
                $longitude = null;
            }
        }

        if ($place_id === null) {
            $exists_query = DB::query()
                ->select('*')
                ->from('place_location')
                ->whereEqual('place', $name);

            if ($parent_id === null) {
                $exists_query = $exists_query->whereNull('parent_id');
            } else {
                $exists_query = $exists_query->whereEqual('parent_id', $parent_id);
            }

            if (!$exists_query->exists()) {
                DB::query(table: 'place_location')->insert(values: [
                    'parent_id' => $parent_id,
                    'place'     => $name,
                    'latitude'  => $latitude,
                    'longitude' => $longitude,
                ]);

                $message = I18N::translate('The location has been created', e($name));
                FlashMessages::addMessage($message, 'success');
            }
        } else {
            DB::query(table: 'place_location')
                ->whereEqual('id', $place_id)
                ->update([
                    'place'     => $name,
                    'latitude'  => $latitude,
                    'longitude' => $longitude,
                ]);

            $message = I18N::translate('The details for “%s” have been updated.', e($name));
            FlashMessages::addMessage($message, 'success');
        }

        return redirect($url->value);
    }
}
