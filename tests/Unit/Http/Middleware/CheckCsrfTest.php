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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Middleware;

use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\SearchQuickAction;
use Fisharebest\Webtrees\Http\Middleware\CheckCsrf;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function response;

#[CoversClass(CheckCsrf::class)]
class CheckCsrfTest extends TestCase
{
    public function testMiddleware(): void
    {
        $handler = self::createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(response());

        $uri_factory = Registry::container()->get(UriFactoryInterface::class);
        self::assertInstanceOf(UriFactoryInterface::class, $uri_factory);

        $request = self::createRequest(HttpRequestMethod::POST->value)
            ->withUri($uri_factory->createUri('https://example.com'));

        $middleware = new CheckCsrf();
        $response   = $middleware->process($request, $handler);

        self::assertSame(HttpStatusCode::Found->value, $response->getStatusCode());
        self::assertSame('https://example.com', $response->getHeaderLine('Location'));
    }

    /**
     * @param array<string,string> $params
     */
    #[TestWith([['query' => 'Smith']])]
    #[TestWith([['query' => 'Smith', '_csrf' => 'expired']])]
    public function testQuickSearchDoesNotRequireCurrentToken(array $params): void
    {
        $expected = response();
        $handler  = self::createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($expected);

        $request = self::createRequest(HttpRequestMethod::POST->value)
            ->withAttribute('route', new Route('/search-quick', SearchQuickAction::class))
            ->withParsedBody($params);

        $response = (new CheckCsrf())->process($request, $handler);

        self::assertSame($expected, $response);
    }
}
