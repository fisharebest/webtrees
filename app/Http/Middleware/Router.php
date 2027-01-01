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

namespace Fisharebest\Webtrees\Http\Middleware;

use Fisharebest\Webtrees\Http\Controllers\NotFound;
use Fisharebest\Webtrees\Http\MiddlewarePipeline;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Http\Routing\RouteCollection;
use Fisharebest\Webtrees\Http\Routing\RouteMatcher;
use Fisharebest\Webtrees\Http\Routing\TreeParameterResolver;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function in_array;

readonly class Router implements MiddlewareInterface
{
    private const array RECORD_PARAMETERS = [
        'record', 'individual', 'individual1', 'family', 'header', 'location', 'media',
        'note', 'shared_note', 'repository', 'source', 'submission', 'submitter',
    ];

    public function __construct(
        private ModuleService $module_service,
        private RouteCollection $route_collection,
        private TreeParameterResolver $tree_parameter_resolver,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Match the request to a route.
        $path    = (new RequestAttributes($request))->string('route_path');
        $matcher = new RouteMatcher($this->route_collection, Registry::container());
        $result  = $matcher->match($path);

        if ($result->isSuccess()) {
            $route = $result->route;
        } else {
            $route = new Route($path, NotFound::class);
        }

        // Add the route as attribute of the request
        $request = $request->withAttribute('route', $route);

        $route_middleware  = $route->middleware;
        $module_middleware = $this->module_service->findByInterface(MiddlewareInterface::class)->array();

        $middleware = [
            ...$route_middleware,
            CheckCsrf::class,  // Needs the current route, for its exclusion list
            ...$module_middleware,
            InvokeController::class,
        ];

        // Add the matched attributes to the request.
        foreach ($result->attributes as $key => $value) {
            // Route middleware and controllers share the same resolved tree.
            if ($key === 'tree') {
                $tree    = $this->tree_parameter_resolver->deserialize($value, Tree::class);
                $request = $request->withAttribute('tree', $tree);
                Registry::container()->set(Tree::class, $tree);
                continue;
            }

            $request = $request->withAttribute($key, $value);

            // Menus, hit counters and other modules use the primary record regardless of its type.
            if (in_array($key, self::RECORD_PARAMETERS, true)) {
                $request = $request->withAttribute('xref', $value);
            }
        }

        // Save this updated request.  We'll need it in the exception handler.
        Registry::container()->set(ServerRequestInterface::class, $request);

        $pipeline = new MiddlewarePipeline(container: Registry::container());

        return $pipeline
            ->build(middleware: $middleware)
            ->handle(request: $request);
    }
}
