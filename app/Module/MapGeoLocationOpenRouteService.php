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

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Webtrees\I18N;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class MapLocationOpenRouteService - use geonames to find locations
 */
class MapGeoLocationOpenRouteService extends AbstractModule implements ModuleConfigInterface, ModuleMapGeoLocationInterface
{
    use ModuleConfigTrait;
    use ModuleMapGeoLocationTrait;

    /**
     * Name of the map provider.
     */
    public function title(): string
    {
        return /* I18N: https://openrouteservice.org */ I18N::translate('OpenRouteService') . ' — ' . I18N::translate('Geolocation');
    }

    public function isEnabledByDefault(): bool
    {
        return false;
    }

    public function getAdminAction(): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse('modules/openrouteservice/config', [
            'api_key' => $this->getPreference('api_key'),
            'title'   => $this->title(),
        ]);
    }

    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->saveConfigPreferences($request, ['api_key']);
    }
}
