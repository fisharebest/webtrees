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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Controllers;

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\DeleteUser;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\User;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(DeleteUser::class)]
class DeleteUserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testDeleteUser(): void
    {
        $user = self::createStub(User::class);
        $user->method('id')->willReturn(1);

        $user_service = $this->createMock(UserService::class);
        $user_service->expects($this->once())->method('find')->willReturn($user);

        $controller = new DeleteUser($user_service);
        $response   = $controller->post($user->id());

        self::assertSame(HttpStatusCode::NoContent->value, $response->getStatusCode());
    }

    public function testDeleteNonExistingUser(): void
    {
        $this->expectException(HttpNotFoundException::class);
        $this->expectExceptionMessage('You do not have permission to view this page.');

        $user_service = $this->createMock(UserService::class);
        $user_service->expects($this->once())->method('find')->willReturn(null);

        $controller = new DeleteUser($user_service);
        $controller->post(98765);
    }

    public function testCannotDeleteAdministrator(): void
    {
        $this->expectException(HttpForbiddenException::class);
        $this->expectExceptionMessage('You do not have permission to view this page.');

        $user = $this->createMock(User::class);
        $user->method('id')->willReturn(1);
        $user->expects($this->once())->method('getPreference')->with(UserInterface::PREF_IS_ADMINISTRATOR)->willReturn('1');

        $user_service = $this->createMock(UserService::class);
        $user_service->expects($this->once())->method('find')->willReturn($user);

        $controller = new DeleteUser($user_service);
        $controller->post($user->id());
    }

    public function testMalformedRouteIdIsRejectedBeforeUserLookup(): void
    {
        $user_service = $this->createMock(UserService::class);
        $user_service->expects($this->never())->method('find');
        Registry::container()->set(DeleteUser::class, new DeleteUser($user_service));
        $request = self::createRequest('POST', params: ['user_id' => '12'], attributes: ['user_id' => '12abc'])
            ->withAttribute('route', new Route('/users/delete/{user_id}', DeleteUser::class));

        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }
}
