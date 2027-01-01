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

use Fisharebest\Webtrees\Module\AncestorsChartModule;
use Psr\Http\Message\ResponseInterface;

final class RedirectAncestryPhp extends AbstractChartRedirect
{
    private const array CHART_STYLES = [
        0 => AncestorsChartModule::CHART_STYLE_TREE,
        1 => AncestorsChartModule::CHART_STYLE_TREE,
        2 => AncestorsChartModule::CHART_STYLE_INDIVIDUALS,
        3 => AncestorsChartModule::CHART_STYLE_FAMILIES,
    ];

    public function get(
        string|null $ged = null,
        string $rootid = '',
        string $PEDIGREE_GENERATIONS = AncestorsChartModule::DEFAULT_GENERATIONS,
        string $chart_style = '',
    ): ResponseInterface {
        return $this->redirect(AncestorsChartModule::class, $ged, $rootid, [
            'generations' => $PEDIGREE_GENERATIONS,
            'style'       => self::CHART_STYLES[$chart_style] ?? AncestorsChartModule::DEFAULT_STYLE,
        ]);
    }
}
