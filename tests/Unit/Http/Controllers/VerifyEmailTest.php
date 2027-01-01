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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\VerifyEmail;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(VerifyEmail::class)]
class VerifyEmailTest extends TestCase
{
    public function testVerificationNotifiesAdministratorsOnlyOnce(): void
    {
        self::createDatabase();
        $users = Registry::container()->get(UserService::class);
        $admin = $users->create('admin', 'Administrator', 'admin@example.org', 'secret');
        $admin->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user = $users->create('new-user', 'New User', 'new@example.org', 'secret');
        $user->setPreference(UserInterface::PREF_VERIFICATION_TOKEN, 'verification-token');

        $email = $this->createMock(EmailService::class);
        $email->expects(self::once())->method('send')->willReturn(true);
        Registry::container()->set(EmailService::class, $email);
        Registry::container()->set(ModuleThemeInterface::class, self::createStub(ModuleThemeInterface::class));
        $request = self::createRequest(attributes: ['username' => 'new-user', 'token' => 'verification-token'])
            ->withAttribute('route', new Route('/', VerifyEmail::class));
        $controller = Registry::container()->get(InvokeController::class);
        $handler    = self::createStub(RequestHandlerInterface::class);

        $controller->process($request, $handler);
        $verified = $users->findByUserName('new-user');
        self::assertNotNull($verified);
        self::assertSame('1', $verified->getPreference(UserInterface::PREF_IS_EMAIL_VERIFIED));
        self::assertSame('', $verified->getPreference(UserInterface::PREF_VERIFICATION_TOKEN));

        $controller->process($request, $handler);
        $controller->process($request->withAttribute('token', ''), $handler);
        self::assertSame(1, DB::query()->from('message')->count());
        self::assertSame('New user at https://webtrees.test', DB::query()->from('message')->value('subject'));
    }
}
