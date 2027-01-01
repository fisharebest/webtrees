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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\InteractiveTree\TreeView;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;
use function response;
use function route;
use function view;

/**
 * Class InteractiveTreeModule
 * Tip : you could change the number of generations loaded before ajax calls both in individual page and in treeview page to optimize speed and server load
 */
class InteractiveTreeModule extends AbstractModule implements ModuleChartInterface, ModuleTabInterface
{
    use ModuleChartTrait;
    use ModuleTabTrait;

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Interactive tree');
    }

    public function description(): string
    {
        /* I18N: Description of the “Interactive tree” module */
        return I18N::translate('An interactive tree, showing all the ancestors and descendants of an individual.');
    }

    /**
     * The default position for this tab.  It can be changed in the control panel.
     */
    public function defaultTabOrder(): int
    {
        return 7;
    }

    /**
     * Generate the HTML content of this tab.
     */
    public function getTabContent(Individual $individual): string
    {
        $treeview = new TreeView();
        $html     = $treeview->drawViewport($individual, 3);

        return view('modules/interactive-tree/tab', [
            'html' => $html,
        ]);
    }

    /**
     * Is this tab empty? If so, we don't always need to display it.
     */
    public function hasTabContent(Individual $individual): bool
    {
        return $individual->facts(['FAMC', 'FAMS'])->isNotEmpty();
    }

    /**
     * A greyed out tab has no actual content, but may perhaps have
     * options to create content.
     */
    public function isGrayedOut(Individual $individual): bool
    {
        return false;
    }

    /**
     * Can this tab load asynchronously?
     */
    public function canLoadAjax(): bool
    {
        return true;
    }

    /**
     * CSS class for the URL.
     */
    public function chartMenuClass(): string
    {
        return 'menu-chart-tree';
    }

    /**
     * Return a menu item for this chart - for use in individual boxes.
     */
    public function chartBoxMenu(Individual $individual): Menu|null
    {
        return $this->chartMenu($individual);
    }

    /**
     * The title for a specific instance of this chart.
     */
    public function chartTitle(Individual $individual): string
    {
        /* I18N: %s is an individual’s name */
        return I18N::translate('Interactive tree of %s', $individual->fullName());
    }

    /**
     * The URL for this chart.
     *
     * @param array<bool|int|string|array<string>|null> $parameters
     */
    public function chartUrl(Individual $individual, array $parameters = []): string
    {
        return route(ModuleAction::class, [
                'module' => $this->name(),
                'action' => 'Chart',
                'xref'   => $individual,
                'tree'    => $individual->tree(),
            ] + $parameters);
    }

    public function getChartAction(ServerRequestInterface $request): ResponseInterface
    {
        $attributes = new RequestAttributes($request);
        $tree       = $attributes->tree();
        $user       = $attributes->user();
        $xref       = (new Validate())->xref((new RequestQuery($request))->string('xref'), 'xref');

        Auth::checkComponentAccess($this, ModuleChartInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make($xref, $tree);
        Auth::checkRecordAccess($individual);

        $html = (new TreeView())->drawViewport($individual, 4);

        return $this->viewResponse('modules/interactive-tree/page', [
            'html'       => $html,
            'individual' => $individual,
            'module'     => $this->name(),
            'title'      => $this->chartTitle($individual),
            'tree'       => $tree,
        ]);
    }

    public function postChartAction(ServerRequestInterface $request): ResponseInterface
    {
        $fields = new RequestBody($request);
        $xref   = (new Validate())->xref($fields->string('xref'), 'xref');

        return redirect(route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'Chart',
            'tree'   => (new RequestAttributes($request))->tree(),
            'xref'   => $xref,
        ]));
    }

    public function getDetailsAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = (new RequestAttributes($request))->tree();
        $xref = (new Validate())->xref((new RequestQuery($request))->string('pid'), 'pid');

        $individual = Registry::individualFactory()->make($xref, $tree);
        Auth::checkRecordAccess($individual);

        return response((new TreeView())->getDetails($individual));
    }

    public function getIndividualsAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree  = (new RequestAttributes($request))->tree();
        $query = (new RequestQuery($request))->string('q');

        return response((new TreeView())->getIndividuals($tree, $query))->withHeader('Content-Type', 'application/json');
    }
}
