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
use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\ModuleReportInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Report\ParserSetup;
use Fisharebest\Webtrees\Report\PlaceholderExpander;
use Fisharebest\Webtrees\Report\ReportDestination;
use Fisharebest\Webtrees\Report\ReportFormat;
use Fisharebest\Webtrees\Report\ReportOptions;
use Fisharebest\Webtrees\Report\VariableTable;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function explode;
use function redirect;
use function route;
use function view;

final class ReportSetup
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private ModuleService $module_service,
        private Validate $validate,
    ) {
    }

    public function get(Tree $tree, string $report, string $xref = ''): ResponseInterface
    {
        $module = $this->module_service->findByName($report);

        if (!$module instanceof ModuleReportInterface) {
            return redirect(route(ReportList::class, ['tree' => $tree]));
        }

        Auth::checkComponentAccess($module, ModuleReportInterface::class, $tree, $this->user);

        if ($xref !== '') {
            $this->validate->xref($xref, 'xref');
        }

        $filename = $module->resourcesFolder() . $module->xmlFilename();
        $parser   = new ParserSetup($filename);
        $parser->process();
        $description = $parser->reportDescription();
        $title       = $parser->reportTitle();
        $inputs      = [];

        foreach ($parser->reportInputs() as $n => $input) {
            $attributes = [
                'id'    => 'input-' . $n,
                'name'  => 'vars[' . $input->name . ']',
                'class' => $input->type === 'checkbox' ? 'form-control-check' : 'form-control',
            ];

            $control = '';
            $extra   = '';

            switch ($input->lookup) {
                case 'INDI':
                    $control = view('components/select-individual', [
                        'id'         => 'input-' . $n,
                        'name'       => 'vars[' . $input->name . ']',
                        'individual' => Registry::individualFactory()->make($xref, $tree),
                        'tree'       => $tree,
                        'required'   => true,
                    ]);
                    break;

                case 'FAM':
                    $control = view('components/select-family', [
                        'id'       => 'input-' . $n,
                        'name'     => 'vars[' . $input->name . ']',
                        'family'   => Registry::familyFactory()->make($xref, $tree),
                        'tree'     => $tree,
                        'required' => true,
                    ]);
                    break;

                case 'SOUR':
                    $control = view('components/select-source', [
                        'id'       => 'input-' . $n,
                        'name'     => 'vars[' . $input->name . ']',
                        'family'   => Registry::sourceFactory()->make($xref, $tree),
                        'tree'     => $tree,
                        'required' => true,
                    ]);
                    break;

                case 'DATE':
                    // Need to know if the user prefers DMY/MDY/YMD so we can validate dates properly.
                    $dmy = I18N::language()->dateOrder();

                    $attributes += [
                        'type'     => 'text',
                        'value'    => $input->default,
                        'dir'      => 'ltr',
                        'data-wt-reformat-date-order' => $dmy,
                    ];
                    $control    = '<input ' . Html::attributes($attributes) . '>';
                    $extra      = view('edit/input-addon-calendar', ['id' => 'input-' . $n]);
                    break;

                default:
                    switch ($input->type) {
                        case 'text':
                            $attributes += [
                                'type'  => 'text',
                                'value' => $input->default,
                            ];
                            $control    = '<input ' . Html::attributes($attributes) . '>';
                            break;

                        case 'checkbox':
                            $attributes += [
                                'type'    => 'checkbox',
                                'checked' => (bool) $input->default,
                            ];
                            $control    = '<input ' . Html::attributes($attributes) . '>';
                            break;

                        case 'select':
                            $options = [];
                            foreach (explode('|', $input->options) as $option) {
                                [$key, $value] = explode('=>', $option);
                                $placeholder_expander = new PlaceholderExpander(new VariableTable([]));
                                $options[$key]        = $placeholder_expander->applyI18nFunctions($value);
                            }
                            $control = view('components/select', ['name' => 'vars[' . $input->name . ']', 'id' => 'input-' . $n, 'selected' => $input->default, 'options' => $options]);
                            break;
                    }
            }

            $inputs[] = $input->withControl($control, $extra);
        }

        $destination = $this->user->getPreference('default-report-destination', ReportDestination::View->value);
        $format      = $this->user->getPreference('default-report-format', ReportFormat::Pdf->value);

        return $this->viewResponse('report-setup-page', [
            'description' => $description,
            'destination' => $destination,
            'format'      => $format,
            'inputs'      => $inputs,
            'report'      => $report,
            'title'       => $title,
            'tree'        => $tree,
        ]);
    }

    /**
     * @param array<mixed> $varnames
     * @param array<mixed> $vars
     */
    public function post(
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

        return redirect(route(ReportGenerate::class, [
            'tree'   => $tree,
            'report' => $report,
        ] + $options->parameters()));
    }
}
