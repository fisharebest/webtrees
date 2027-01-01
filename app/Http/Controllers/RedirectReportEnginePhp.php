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
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Report\ReportDestination;
use Fisharebest\Webtrees\Report\ReportFormat;
use Fisharebest\Webtrees\Report\ReportOptions;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Psr\Http\Message\ResponseInterface;

use function basename;
use function dirname;
use function route;

final class RedirectReportEnginePhp
{
    public function __construct(
        private TreeService $tree_service,
    ) {
    }

    /**
     * @param array<mixed> $varnames
     * @param array<mixed> $vars
     */
    public function get(
        string $report,
        string|null $ged = null,
        string $action = '',
        ReportFormat $format = ReportFormat::Pdf,
        ReportDestination $destination = ReportDestination::View,
        array $varnames = [],
        array $vars = [],
    ): ResponseInterface {
        if ($action !== 'run') {
            throw new HttpGoneException();
        }

        $tree    = $this->tree_service->all()->get($ged ?? Site::getPreference('DEFAULT_GEDCOM')) ?? throw new HttpGoneException();
        $options = new ReportOptions($format, $destination, $varnames, $vars);

        $url = route(ReportGenerate::class, [
            'report' => basename(dirname($report)),
            'tree'   => $tree,
        ] + $options->parameters());

        return Registry::responseFactory()
            ->redirectUrl($url, HttpStatusCode::MovedPermanently)
            ->withHeader('Link', '<' . $url . '>; rel="canonical"');
    }
}
