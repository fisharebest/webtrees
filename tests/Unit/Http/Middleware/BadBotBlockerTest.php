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

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Http\Middleware\BadBotBlocker;
use Fisharebest\Webtrees\Services\NetworkService;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Server\RequestHandlerInterface;

use function response;

#[CoversClass(BadBotBlocker::class)]
class BadBotBlockerTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(BadBotBlocker::class));
    }

    public function testBuildIdContaining008IsNotBlocked(): void
    {
        $ua = 'Mozilla/5.0 (Linux; Android 17; Pixel 11 Pro Build/CP4A.261205.008.B2; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/159.0.8154.107 Mobile Safari/537.36';

        self::assertSame(HttpStatusCode::OK->value, $this->statusForUserAgent($ua));
    }

    public function test80legsIsBlocked(): void
    {
        $ua = 'Mozilla/5.0 (compatible; 008/0.83; http://www.80legs.com/webcrawler.html) Gecko/2008032620';

        self::assertSame(HttpStatusCode::NotAcceptable->value, $this->statusForUserAgent($ua));
    }

    private function statusForUserAgent(string $ua): int
    {
        $request = (new Psr17Factory())
            ->createServerRequest('GET', 'https://webtrees.test/', ['HTTP_USER_AGENT' => $ua])
            ->withAttribute('client-ip', '127.0.0.1')
            ->withCookieParams(['x' => 'y']);

        $handler = self::createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(response('content'));

        $middleware = new BadBotBlocker(new NetworkService());

        return $middleware->process($request, $handler)->getStatusCode();
    }
}
