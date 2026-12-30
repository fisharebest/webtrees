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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\Messages;
use Fisharebest\Webtrees\Module\UserMessagesModule;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function e;
use function route;

#[CoversClass(UserMessagesModule::class)]
class UserMessagesModuleTest extends TestCase
{
    public function testBlockLinksToFiveMostRecentMessagesWithoutBodies(): void
    {
        self::createDatabase();
        $tree         = (new TreeService(new GedcomImportService()))->create('family', 'Family');
        $user_service = new UserService(new SystemClock());
        $user         = $user_service->create('recipient', 'Recipient', 'recipient@example.org', 'secret');
        Auth::login($user);

        for ($number = 1; $number <= 6; ++$number) {
            DB::query(table: 'message')->insert([
                'message_id' => $number,
                'sender'     => 'sender@example.org',
                'ip_address' => '127.0.0.1',
                'user_id'    => $user->id(),
                'subject'    => 'Subject ' . $number,
                'body'       => 'Private body',
                'created'    => DB::now(),
            ]);
        }

        $module = new UserMessagesModule(new MessageService(new EmailService(), $user_service));
        $module->setName('user_messages');
        $html = $module->getBlock($tree, 1, UserMessagesModule::CONTEXT_USER_PAGE);

        self::assertStringContainsString('6 messages', $html);
        self::assertStringContainsString(e(route(Messages::class, ['tree' => $tree->name(), 'message_id' => 6])) . '#subject6', $html);
        self::assertStringContainsString('Subject 2', $html);
        self::assertStringNotContainsString('Subject 1', $html);
        self::assertStringNotContainsString('Private body', $html);
        self::assertStringNotContainsString('<form', $html);
    }
}
