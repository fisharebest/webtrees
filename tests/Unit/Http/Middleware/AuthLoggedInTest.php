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
use Fisharebest\Webtrees\Http\Middleware\AuthLoggedIn;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function response;

#[CoversClass(AuthLoggedIn::class)]
#[CoversClass(RequestAttributes::class)]
class AuthLoggedInTest extends TestCase
{
    #[TestWith([[]])]
    #[TestWith([["\xff"]])]
    public function testLoggedInUserOnlyRequiresUserAttribute(mixed $unrelated): void
    {
        $request = self::createRequest()
            ->withAttribute('user', self::createStub(User::class))
            ->withAttribute('nested', $unrelated);
        $handler = self::createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(response('allowed'));

        self::assertSame('allowed', (string) (new AuthLoggedIn())->process($request, $handler)->getBody());
    }

    #[TestWith(['tree', 'first'])]
    #[TestWith(['user', null])]
    #[TestWith(['user', 'admin'])]
    public function testRejectsInvalidAttributes(string $name, mixed $value): void
    {
        $request = self::createRequest()->withAttribute($name, $value);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $this->expectException(HttpBadRequestException::class);
        (new AuthLoggedIn())->process($request, $handler);
    }
}
