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
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function response;
use function view;

/**
 * Trait ModuleTabTrait - default implementation of ModuleTabInterface
 */
trait ModuleTabTrait
{
    // The default position for this tab.  It can be changed in the control panel.
    protected int $tab_order;

    abstract public function title(): string;

    /**
     * The text that appears on the tab.
     */
    public function tabTitle(): string
    {
        return $this->title();
    }

    /**
     * Get the current access level for a module
     *
     * @template T of ModuleInterface
     *
     * @param class-string<T> $interface
     */
    abstract public function accessLevel(Tree $tree, string $interface): AccessLevel;

    /**
     * Users change change the order of tabs using the control panel.
     */
    public function setTabOrder(int $tab_order): void
    {
        $this->tab_order = $tab_order;
    }

    /**
     * Users change change the order of tabs using the control panel.
     */
    public function getTabOrder(): int
    {
        return $this->tab_order ?? $this->defaultTabOrder();
    }

    /**
     * The default position for this tab.  It can be changed in the control panel.
     */
    public function defaultTabOrder(): int
    {
        return 9999;
    }

    /**
     * This module handles the following facts - so don't show them on the "Facts and events" tab.
     *
     * @return Collection<string>
     */
    public function supportedFacts(): Collection
    {
        return new Collection();
    }

    /**
     * Generate the HTML content of this tab.
     */
    public function getTabContent(Individual $individual): string
    {
        return '';
    }

    public function getTabAction(ServerRequestInterface $request): ResponseInterface
    {
        $attributes = new RequestAttributes($request);
        $tree       = $attributes->tree();
        $user       = $attributes->user();
        $xref       = (new Validate())->xref((new RequestQuery($request))->string('xref'), 'xref');

        $record = Registry::individualFactory()->make($xref, $tree);
        Auth::checkRecordAccess($record);

        if ($this->accessLevel($tree, ModuleTabInterface::class)->disallows(Auth::accessLevel($tree, $user))) {
            throw new HttpForbiddenException();
        }

        $layout = view('layouts/ajax', [
            'content' => $this->getTabContent($record),
        ]);

        return response($layout);
    }
}
