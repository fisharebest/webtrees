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
use Fisharebest\Webtrees\Http\Middleware\CompressResponse;
use Fisharebest\Webtrees\Services\PhpService;
use Fisharebest\Webtrees\Tests\TestCase;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function gzdecode;
use function gzinflate;
use function response;

#[CoversClass(CompressResponse::class)]
class CompressResponseTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(CompressResponse::class));
    }

    public function testEmptyResponseIsNotCompressed(): void
    {
        foreach (['gzip', 'deflate'] as $encoding) {
            $response = $this->compress(response(), $encoding);

            self::assertSame(HttpStatusCode::NoContent->value, $response->getStatusCode());
            self::assertFalse($response->hasHeader('content-encoding'));
            self::assertSame('', (string) $response->getBody());
        }
    }

    public function testResponseWithContentIsCompressed(): void
    {
        $response = $this->compress(response('content'), 'gzip');

        self::assertSame('gzip', $response->getHeaderLine('content-encoding'));
        self::assertSame('content', gzdecode((string) $response->getBody()));

        $response = $this->compress(response('content'), 'deflate');

        self::assertSame('deflate', $response->getHeaderLine('content-encoding'));
        self::assertSame('content', gzinflate((string) $response->getBody()));
    }

    private function compress(ResponseInterface $response, string $encoding): ResponseInterface
    {
        $request = self::createRequest()->withHeader('accept-encoding', $encoding);

        $handler = self::createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        $middleware = new CompressResponse(new PhpService(), new Psr17Factory());

        return $middleware->process($request, $handler);
    }
}
