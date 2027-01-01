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
use Fisharebest\Webtrees\Http\Exceptions\HttpGoneException;
use Fisharebest\Webtrees\Module\InteractiveTreeModule;
use Fisharebest\Webtrees\Module\PedigreeMapModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Psr\Http\Message\ResponseInterface;

final class RedirectModulePhp
{
    public function __construct(
        private ModuleService $module_service,
        private TreeService $tree_service,
    ) {
    }

    public function get(
        string|null $ged = null,
        string $mod = '',
        string $mod_action = '',
        string $rootid = '',
        string $PEDIGREE_GENERATIONS = PedigreeMapModule::DEFAULT_GENERATIONS,
    ): ResponseInterface {
        $tree       = $this->tree_service->all()->get($ged ?? Site::getPreference('DEFAULT_GEDCOM')) ?? throw new HttpGoneException();
        $individual = Registry::individualFactory()->make($rootid, $tree) ?? throw new HttpGoneException();

        if ($mod === 'googlemap' && $mod_action === 'pedigree_map') {
            $module = $this->module_service->findByInterface(PedigreeMapModule::class)->first() ?? throw new HttpGoneException();
            $url    = $module->chartUrl($individual, ['generations' => $PEDIGREE_GENERATIONS]);

            return Registry::responseFactory()->redirectUrl($url, HttpStatusCode::MovedPermanently);
        }

        if ($mod === 'tree' && $mod_action === 'treeview') {
            $module = $this->module_service->findByInterface(InteractiveTreeModule::class)->first() ?? throw new HttpGoneException();
            $url    = $module->chartUrl($individual);

            return Registry::responseFactory()
                ->redirectUrl($url, HttpStatusCode::MovedPermanently)
                ->withHeader('Link', '<' . $url . '>; rel="canonical"');
        }

        throw new HttpGoneException();
    }
}
