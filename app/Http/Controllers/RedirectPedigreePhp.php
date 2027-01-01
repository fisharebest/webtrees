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

use Fisharebest\Webtrees\Module\PedigreeChartModule;
use Psr\Http\Message\ResponseInterface;

final class RedirectPedigreePhp extends AbstractChartRedirect
{
    private const array CHART_STYLES = [
        0 => PedigreeChartModule::STYLE_RIGHT,
        1 => PedigreeChartModule::STYLE_RIGHT,
        2 => PedigreeChartModule::STYLE_UP,
        3 => PedigreeChartModule::STYLE_DOWN,
    ];

    public function get(
        string|null $ged = null,
        string $rootid = '',
        string $generations = PedigreeChartModule::DEFAULT_GENERATIONS,
        string $orientation = '',
    ): ResponseInterface {
        return $this->redirect(PedigreeChartModule::class, $ged, $rootid, [
            'generations' => $generations,
            'style'       => self::CHART_STYLES[$orientation] ?? PedigreeChartModule::DEFAULT_STYLE,
        ]);
    }
}
