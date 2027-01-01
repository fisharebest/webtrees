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

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\ClientIp;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function class_exists;

#[CoversClass(ClientIp::class)]
class ClientIpTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(ClientIp::class));
    }

    #[TestWith(['trusted_headers', ['X-Forwarded-For']])]
    #[TestWith(['trusted_proxies', "\xff"])]
    public function testMalformedProxySettingsAreRejected(string $name, mixed $value): void
    {
        $request = self::createRequest()->withAttribute($name, $value);

        $this->expectException(HttpBadRequestException::class);
        (new ClientIp())->process($request, self::createStub(RequestHandlerInterface::class));
    }
}
