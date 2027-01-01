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

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Exceptions\HttpGoneException;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Psr\Http\Message\ResponseInterface;

abstract class AbstractChartRedirect
{
    public function __construct(
        private UserInterface $user,
        private ModuleService $module_service,
        private TreeService $tree_service,
    ) {
    }

    /**
     * @param class-string<ModuleChartInterface> $module_class
     * @param array<string,bool|int|string|list<string>> $parameters
     */
    protected function redirect(
        string $module_class,
        string|null $ged,
        string $xref = '',
        array $parameters = [],
    ): ResponseInterface {
        $tree = $this->tree_service->all()->get($ged ?? Site::getPreference('DEFAULT_GEDCOM')) ?? throw new HttpGoneException();

        $module = $this->module_service
            ->findByComponent(ModuleChartInterface::class, $tree, $this->user)
            ->first(static fn (ModuleChartInterface $module): bool => $module instanceof $module_class) ?? throw new HttpGoneException();

        $individual = $xref === '' ? null : Registry::individualFactory()->make($xref, $tree);
        $individual ??= $tree->significantIndividual($this->user);

        $url = $module->chartUrl($individual, $parameters);

        return Registry::responseFactory()
            ->redirectUrl($url, HttpStatusCode::MovedPermanently)
            ->withHeader('Link', '<' . $url . '>; rel="canonical"');
    }
}
