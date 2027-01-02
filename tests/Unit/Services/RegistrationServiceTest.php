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

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\RegistrationService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(RegistrationService::class)]
class RegistrationServiceTest extends TestCase
{
    private const string BASE_URL = 'https://webtrees.test';

    private RegistrationService $registration_service;

    private UserService $user_service;

    protected function setUp(): void
    {
        parent::setUp();

        self::createDatabase();

        $email_service = self::createStub(EmailService::class);
        $email_service->method('isValidEmail')->willReturn(true);
        $email_service->method('send')->willReturn(true);

        $this->user_service         = new UserService(new SystemClock());
        $this->registration_service = new RegistrationService($email_service, $this->user_service);
    }

    public function testIsRegistrationAllowed(): void
    {
        Site::setPreference('USE_REGISTRATION_MODULE', '');
        self::assertFalse($this->registration_service->isRegistrationAllowed());

        Site::setPreference('USE_REGISTRATION_MODULE', '1');
        self::assertTrue($this->registration_service->isRegistrationAllowed());
    }

    #[TestWith(['', 'new@example.com', 'All fields must be completed.'])]
    #[TestWith(['new', 'new<@example.com', 'Please enter a valid email address.'])]
    #[TestWith(['user', 'new@example.com', 'Duplicate username. A user with that username already exists. Please choose another username.'])]
    #[TestWith(['new', 'user@example.com', 'Duplicate email address. A user with that email already exists.'])]
    public function testCheckRegistrationDetailsRejectsInvalidDetails(string $username, string $email, string $error): void
    {
        $this->user_service->create('user', 'User', 'user@example.com', 'secret');

        self::assertSame($error, $this->registration_service->checkRegistrationDetails($username, $email, 'New', 'Please register me', 'secret', self::BASE_URL));
    }

    public function testCheckRegistrationDetailsRejectsExternalLinks(): void
    {
        $error = $this->registration_service->checkRegistrationDetails('new', 'new@example.com', 'New', 'Visit https://spam.example.com', 'secret', self::BASE_URL);

        self::assertStringStartsWith('You are not allowed to send messages that contain external links.', (string) $error);
    }

    public function testCheckRegistrationDetailsAcceptsValidDetails(): void
    {
        self::assertNull($this->registration_service->checkRegistrationDetails('new', 'new@example.com', 'New', 'Please register me', 'secret', self::BASE_URL));
    }

    public function testRegisterCreatesAnAccountThatNeedsVerificationAndApproval(): void
    {
        $user = $this->registration_service->register('new', 'new@example.com', 'New', 'secret', 'Please register me', self::BASE_URL, null, '127.0.0.1');

        self::assertSame('new', $user->userName());
        self::assertSame('', $user->getPreference(UserInterface::PREF_IS_EMAIL_VERIFIED));
        self::assertSame('', $user->getPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED));
        self::assertSame('', $user->getPreference(UserInterface::PREF_IS_ADMINISTRATOR));
        self::assertNotSame('', $user->getPreference(UserInterface::PREF_VERIFICATION_TOKEN));
        self::assertSame('Please register me', $user->getPreference(UserInterface::PREF_NEW_ACCOUNT_COMMENT));
    }

    public function testRegisterSendsAMessageToTheAdministrators(): void
    {
        $administrator = $this->user_service->create('admin', 'Admin', 'admin@example.com', 'secret');
        $administrator->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');

        $this->registration_service->register('new', 'new@example.com', 'New', 'secret', 'Please register me', self::BASE_URL, null, '127.0.0.1');

        self::assertSame(1, DB::query()->from('message')->whereEqual('user_id', $administrator->id())->count());
    }
}
