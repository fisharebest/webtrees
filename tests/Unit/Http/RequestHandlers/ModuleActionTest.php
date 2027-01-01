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

namespace Fisharebest\Webtrees\Tests\Unit\Http\RequestHandlers;

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleInterface;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;

use function response;

#[CoversClass(ModuleAction::class)]
class ModuleActionTest extends TestCase
{
    public function testActionMustComeFromTheRoute(): void
    {
        $request = self::createRequest(query: ['action' => 'Test'], attributes: ['module' => 'test']);
        $module_service = $this->createMock(ModuleService::class);
        $module_service->expects($this->never())->method('findByName');

        $this->expectException(HttpBadRequestException::class);
        (new ModuleAction($module_service))->handle($request);
    }

    public function testModuleAction(): void
    {
        $module_service = $this->createMock(ModuleService::class);
        $module_service
            ->expects($this->once())
            ->method('findByName')
            ->with('test')
            ->willReturn($this->fooModule());

        $user     = new GuestUser();
        $request  = self::createRequest()
            ->withAttribute('module', 'test')
            ->withAttribute('action', 'Test')
            ->withAttribute('user', $user);
        $handler  = new ModuleAction($module_service);
        $response = $handler->handle($request);

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        self::assertSame('It works!', (string) $response->getBody());
    }

    public function testNonExistingAction(): void
    {
        $this->expectException(HttpNotFoundException::class);
        $this->expectExceptionMessage('You do not have permission to view this page.');

        $module_service = $this->createMock(ModuleService::class);
        $module_service
            ->expects($this->once())
            ->method('findByName')
            ->with('test')
            ->willReturn($this->fooModule());

        $user    = new GuestUser();
        $request = self::createRequest()
            ->withAttribute('module', 'test')
            ->withAttribute('action', 'Testing')
            ->withAttribute('user', $user);
        $handler = new ModuleAction($module_service);
        $handler->handle($request);
    }

    public function testNonExistingModule(): void
    {
        $this->expectException(HttpNotFoundException::class);
        $this->expectExceptionMessage('Module test does not exist');

        $module_service = $this->createMock(ModuleService::class);
        $module_service
            ->expects($this->once())
            ->method('findByName')
            ->with('test')
            ->willReturn(null);

        $user    = new GuestUser();
        $request = self::createRequest()
            ->withAttribute('module', 'test')
            ->withAttribute('action', 'Test')
            ->withAttribute('user', $user);
        $handler = new ModuleAction($module_service);
        $handler->handle($request);
    }

    public function testAdminAction(): void
    {
        $this->expectException(HttpForbiddenException::class);
        $this->expectExceptionMessage('You do not have permission to view this page.');

        $module_service = $this->createMock(ModuleService::class);
        $module_service
            ->expects($this->once())
            ->method('findByName')
            ->with('test')
            ->willReturn($this->fooModule());

        $user    = new GuestUser();
        $request = self::createRequest()
            ->withAttribute('module', 'test')
            ->withAttribute('action', 'Admin')
            ->withAttribute('user', $user);
        $handler = new ModuleAction($module_service);
        $handler->handle($request);
    }

    private function fooModule(): ModuleInterface
    {
        return new class () extends AbstractModule {
            public function getTestAction(): ResponseInterface
            {
                return response('It works!');
            }
        };
    }
}
