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

use Fisharebest\Webtrees\Contracts\CacheFactoryInterface;
use Fisharebest\Webtrees\Http\Middleware\BadBotBlocker;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\NetworkService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(BadBotBlocker::class)]
class BadBotBlockerTest extends TestCase
{
    #[TestWith(['/ping', 'OK'])]
    #[TestWith(['/', 'Not acceptable: bad-asn'])]
    public function testOnlyPingIsAvailableFromBlockedNetworks(string $path, string $expected): void
    {
        $cache = self::createStub(CacheFactoryInterface::class);
        $cache->method('file')->willReturn(Registry::cache()->array());
        Registry::cache($cache);

        $network = self::createStub(NetworkService::class);
        $network->method('findIpRangesForAsn')->willReturn(['127.0.0.0/8']);
        $request = Registry::container()->get(ServerRequestFactoryInterface::class)
            ->createServerRequest('GET', 'https://example.com' . $path, ['HTTP_USER_AGENT' => 'Mozilla/5.0'])
            ->withAttribute('client-ip', '127.0.0.1')
            ->withAttribute('route_path', $path)
            ->withAttribute('block_asn', 'AS64512');
        $handler = self::createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(Registry::responseFactory()->response('OK'));

        $response = (new BadBotBlocker($network))->process($request, $handler);
        self::assertSame($expected, (string) $response->getBody());
    }

    #[TestWith(['Uptime-Kuma'])]
    #[TestWith(['Mozilla/5.0 Safari/605.1.15'])]
    public function testPingDoesNotRequireBrowserOrCookies(string $user_agent): void
    {
        $request = Registry::container()->get(ServerRequestFactoryInterface::class)
            ->createServerRequest('GET', 'https://example.com/foo/ping', ['HTTP_USER_AGENT' => $user_agent])
            ->withAttribute('client-ip', '127.0.0.1')
            ->withAttribute('route_path', '/ping');
        $handler = self::createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->with($request)->willReturn(Registry::responseFactory()->response('OK'));

        $middleware = new BadBotBlocker(self::createStub(NetworkService::class));
        self::assertSame('OK', (string) $middleware->process($request, $handler)->getBody());
    }

    public function testOtherPathsEndingInPingAreFiltered(): void
    {
        $request = Registry::container()->get(ServerRequestFactoryInterface::class)
            ->createServerRequest('GET', 'https://example.com/foo/ping', ['HTTP_USER_AGENT' => 'Uptime-Kuma'])
            ->withAttribute('client-ip', '127.0.0.1')
            ->withAttribute('route_path', '/foo/ping');
        $handler = self::createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        $middleware = new BadBotBlocker(self::createStub(NetworkService::class));
        self::assertSame(406, $middleware->process($request, $handler)->getStatusCode());
    }
}
