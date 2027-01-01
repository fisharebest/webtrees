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

use Fisharebest\Webtrees\Module\PlaceHierarchyListModule;
use Psr\Http\Message\ResponseInterface;

final class RedirectPlaceListPhp extends AbstractListRedirect
{
    public function get(
        string|null $ged = null,
        string $action2 = '',
        string $place_id = '',
    ): ResponseInterface {
        return $this->redirect(PlaceHierarchyListModule::class, $ged, [
            'action2'  => $action2,
            'place_id' => $place_id,
        ]);
    }
}
