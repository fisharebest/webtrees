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

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function array_key_first;
use function http_build_query;
use function is_string;
use function parse_url;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function substr;

use const PHP_URL_PATH;

final readonly class PrettyUrls implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // For sites that do not support URL rewriting, we store the path of the "pretty" URL in
        // a query parameter "route".  This path includes any subfolder.
        $uri   = $request->getUri();
        $query = $request->getQueryParams();
        $route = $query['route'] ?? null;

        // We don't generate an empty route parameter, but a third-party might.
        if (is_string($route) && $route !== '') {
            // We generate URLs with the route parameter first.
            if (array_key_first($query) !== 'route') {
                throw new HttpBadRequestException();
            }

            // Preserve the public URI for redirects and links. Use the route path for internal routing.
            $pretty_url = $uri->withPath($route);
            $path       = $pretty_url->getPath();

            if ((bool) $request->getAttribute('rewrite_urls', false)) {
                // We are creating pretty URLs, but received an ugly one. Probably an old bookmark. Redirect it.
                unset($query['route']);
                $uri = $pretty_url->withQuery(http_build_query($query));

                return Registry::responseFactory()
                    ->redirectUrl($uri, HttpStatusCode::PermanentRedirect)
                    ->withHeader('Link', '<' . $uri . '>; rel="canonical"');
            }
        } else {
            // We don't generate a URL with index.php and no route parameter, but a third party might.
            $path = $uri->getPath();

            if (str_ends_with($path, '/index.php')) {
                $path = substr($path, 0, -strlen('index.php'));
                $uri  = $uri->withPath($path);
            }

            if ($route !== null) {
                // Parameter present, but not a non-empty-string? Ignore it.
                unset($query['route']);
                $uri = $uri->withQuery(http_build_query($query));
            }
        }

        // Keep the installation directory in the public URI, but not in the route path.
        $base_url  = Validator::attributes($request)->string('base_url');
        $base_path = parse_url($base_url, PHP_URL_PATH);

        if (is_string($base_path) && str_starts_with($path, $base_path)) {
            $path = substr($path, strlen($base_path));
        }

        $request = $request->withUri($uri)->withAttribute('route_path', $path);

        return $handler->handle($request);
    }
}
