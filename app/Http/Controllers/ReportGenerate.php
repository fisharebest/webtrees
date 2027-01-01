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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Module\ModuleReportInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Report\HtmlRenderer;
use Fisharebest\Webtrees\Report\ParserGenerate;
use Fisharebest\Webtrees\Report\PdfRenderer;
use Fisharebest\Webtrees\Report\ReportDestination;
use Fisharebest\Webtrees\Report\ReportFormat;
use Fisharebest\Webtrees\Report\ReportOptions;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Webtrees;
use Psr\Http\Message\ResponseInterface;

use function addcslashes;
use function redirect;
use function response;
use function route;
use function strtolower;
use function view;

final class ReportGenerate
{
    public function __construct(
        private UserInterface $user,
        private ModuleService $module_service,
    ) {
    }

    /**
     * @param array<mixed> $varnames
     * @param array<mixed> $vars
     */
    public function get(
        Tree $tree,
        string $report,
        ReportFormat $format,
        ReportDestination $destination,
        array $varnames = [],
        array $vars = [],
    ): ResponseInterface {
        $module = $this->module_service->findByName($report);

        if (!$module instanceof ModuleReportInterface) {
            return redirect(route(ReportList::class, ['tree' => $tree]));
        }

        Auth::checkComponentAccess($module, ModuleReportInterface::class, $tree, $this->user);

        $options = new ReportOptions($format, $destination, $varnames, $vars);

        $this->user->setPreference('default-report-destination', $destination->value);
        $this->user->setPreference('default-report-format', $format->value);

        $renderer = match ($format) {
            ReportFormat::Html => new HtmlRenderer(),
            ReportFormat::Pdf  => new PdfRenderer(),
        };
        $parser = new ParserGenerate(
            report:    $module->resourcesFolder() . $module->xmlFilename(),
            renderer:  $renderer,
            vars:      $options->variables(),
            tree:      $tree,
            author:    Webtrees::NAME . ' ' . Webtrees::VERSION,
            timestamp: Registry::timestampFactory()->now(),
        );
        $parser->process();

        $response = match ($format) {
            ReportFormat::Html => response(view('layouts/report', [
                'content' => $renderer->output(),
                'title'   => $module->title(),
            ])),
            ReportFormat::Pdf => response($renderer->output(), HttpStatusCode::OK, ['content-type' => 'application/pdf']),
        };

        if ($destination === ReportDestination::Download) {
            $filename = addcslashes($report, '"') . '.' . strtolower($format->value);
            $response = $response->withHeader('content-disposition', 'attachment; filename="' . $filename . '"');
        }

        return $response;
    }
}
