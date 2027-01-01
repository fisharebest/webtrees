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

namespace Fisharebest\Webtrees\Http\Parameters;

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * Application context supplied by middleware and the matched route.
 */
final readonly class RequestAttributes extends AbstractRequestParameters
{
    public function __construct(ServerRequestInterface $request)
    {
        parent::__construct($request->getAttributes());
    }

    public function baseUrl(): UriInterface
    {
        $base_url = $this->parameters['base_url'] ?? null;

        return $base_url instanceof UriInterface ? $base_url : throw new HttpBadRequestException('Missing or invalid base_url attribute.');
    }

    public function optionalTree(): Tree|null
    {
        $tree = $this->parameters['tree'] ?? null;
        if ($tree !== null && !$tree instanceof Tree) {
            throw new HttpBadRequestException('Invalid tree attribute.');
        }

        return $tree;
    }

    public function optionalXref(): string
    {
        $xref = $this->string('xref', '');

        return (new Validate())->isXref($xref) ? $xref : '';
    }

    public function route(): Route
    {
        $route = $this->parameters['route'] ?? null;

        return $route instanceof Route ? $route : throw new HttpBadRequestException('Missing or invalid route attribute.');
    }

    public function theme(): ModuleThemeInterface
    {
        $theme = $this->parameters['theme'] ?? null;

        return $theme instanceof ModuleThemeInterface ? $theme : throw new HttpBadRequestException('Missing or invalid theme attribute.');
    }

    public function tree(): Tree
    {
        return $this->optionalTree() ?? throw new HttpBadRequestException('Missing tree attribute.');
    }

    public function user(): UserInterface
    {
        $user = $this->parameters['user'] ?? null;

        return $user instanceof UserInterface ? $user : throw new HttpBadRequestException('Missing or invalid user attribute.');
    }
}
