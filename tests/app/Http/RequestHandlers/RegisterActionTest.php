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

namespace Fisharebest\Webtrees\Http\RequestHandlers;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Module\UserMessagesModule;
use Fisharebest\Webtrees\Services\CaptchaService;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\RateLimitService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function view;

#[CoversClass(RegisterAction::class)]
class RegisterActionTest extends TestCase
{
    protected static bool $uses_database = true;

    public function testInvalidEmailStopsRegistration(): void
    {
        Site::setPreference('USE_REGISTRATION_MODULE', '1');
        $captcha_service = self::createStub(CaptchaService::class);
        $captcha_service->method('isRobot')->willReturn(false);
        $user_service = new UserService();
        $action = new RegisterAction($captcha_service, new EmailService(), new RateLimitService(), $user_service);
        $request = self::createRequest('POST', [], [
            'comments' => 'Please register me',
            'email'    => 'not-an-email',
            'password' => 'secret',
            'realname' => 'New User',
            'username' => 'new-user',
        ]);

        $action->handle($request);

        self::assertSame('Please enter a valid email address.', FlashMessages::getMessages()[0]->text);
        self::assertNull($user_service->findByUserName('new-user'));
        self::assertSame(0, DB::table('message')->count());
    }

    public function testStoredEmailIsEscapedInRegistrationAndMessages(): void
    {
        $tree         = (new TreeService(new GedcomImportService()))->create('family', 'Family');
        $user_service = new UserService();
        $recipient    = $user_service->create('recipient', 'Recipient', 'recipient@example.org', 'secret');
        $user         = $user_service->create('sender', 'Sender', 'a<b>&c@example.org', 'secret');
        Auth::login($recipient);
        DB::table('message')->insert([
            'sender'     => $user->email(),
            'ip_address' => '127.0.0.1',
            'user_id'    => $recipient->id(),
            'subject'    => 'Registration',
            'body'       => 'New account',
        ]);

        $module = new UserMessagesModule($user_service);
        $module->setName('user_messages');
        $messages = $module->getBlock($tree, 1, UserMessagesModule::CONTEXT_EMBED);
        $success  = view('register-success-page', ['title' => 'Registration', 'user' => $user]);

        self::assertStringContainsString('<bdi>a&lt;b&gt;&amp;c@example.org</bdi>', $messages);
        self::assertStringContainsString('<b>a&lt;b&gt;&amp;c@example.org</b>', $success);
    }
}
