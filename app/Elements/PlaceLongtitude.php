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

namespace Fisharebest\Webtrees\Elements;

use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Tree;

use function e;

/**
 * PLACE_LONGITUDE := {Size=5:8}
 * The value specifying the longitudinal coordinate of the place name. The
 * longitude coordinate is Degrees and fraction of degrees east or west of the
 * zero or base meridian coordinate. For example: 168 degrees, 9 minutes, and
 * 3.4 seconds East would be formatted as E168.150944.
 */
class PlaceLongtitude extends AbstractElement
{
    /**
     * An edit control for this data.
     */
    public function edit(string $id, string $name, string $value, Tree $tree): string
    {
        $error = I18N::translate('Enter a longitude between 180° W and 180° E.');

        return '<input class="form-control" type="text" id="' . $id . '" name="' . $name . '" value="' . e($value) . '" data-wt-reformat-longitude="" data-wt-coordinate-error="' . e($error) . '" />';
    }
}
