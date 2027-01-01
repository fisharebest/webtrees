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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\ContactMethod;
use Fisharebest\Webtrees\Http\Controllers\Messages;
use Fisharebest\Webtrees\Http\Controllers\MessagesData;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

use function array_map;
use function json_decode;
use function route;

use const JSON_THROW_ON_ERROR;

#[CoversClass(Messages::class)]
#[CoversClass(MessagesData::class)]
class MessagesTest extends TestCase
{
    public function testInboxPagesAndDeletionAreScopedToTheRecipient(): void
    {
        self::createDatabase();
        $tree         = (new TreeService(new GedcomImportService()))->create('family', 'Family');
        $user_service = new UserService(new SystemClock());
        $user         = $user_service->create('recipient', 'Recipient', 'recipient@example.org', 'secret');
        $other        = $user_service->create('other', 'Alice Smith', 'other@example.org', 'secret');
        Auth::login($user);

        for ($number = 1; $number <= 22; ++$number) {
            DB::query(table: 'message')->insert([
                'message_id' => $number,
                'sender'     => match ($number) {
                    1       => 'visitor@example.org',
                    2       => $other->userName(),
                    default => $other->email(),
                },
                'ip_address' => '127.0.0.1',
                'user_id'    => $number === 22 ? $other->id() : $user->id(),
                'subject'    => 'Subject ' . $number,
                'body'       => 'Body [' . $number . ']',
                'created'    => DB::now(),
            ]);
        }

        $request = self::createRequest('POST', ['message_id' => '21'], attributes: ['tree' => $tree])
            ->withAttribute('route', new Route('/', MessagesData::class));
        Registry::container()->set(ModuleThemeInterface::class, self::createStub(ModuleThemeInterface::class));
        $service    = new MessageService(new EmailService(), $user_service);
        $controller = new Messages($user, $service);
        Registry::container()->set(MessagesData::class, new MessagesData($user, new DatatablesService(), $service));
        $html       = (string) $controller->get($tree, 21)->getBody();
        self::assertStringContainsString('messages-data', $html);
        self::assertStringNotContainsString('Body [1]', $html);

        $params = [
            'length' => '20',
            'order'  => [['column' => '1', 'dir' => 'desc']],
        ];
        $fetch = static function (array $options) use ($request, $params): object {
            $response = Registry::container()->get(InvokeController::class)->process(
                $request->withParsedBody($options + $params),
                self::createStub(RequestHandlerInterface::class),
            );

            return json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR);
        };

        $first = $fetch([]);
        self::assertSame(21, $first->recordsTotal);
        self::assertCount(20, $first->data);
        self::assertCount(3, $first->data[0]);
        self::assertStringContainsString('id="subject21" open', $first->data[0][0]);
        self::assertStringContainsString('name="message_id" value="21"', $first->data[0][0]);
        self::assertStringContainsString('message-compose', $first->data[0][0]);
        self::assertStringContainsString('Body [2]', $first->data[19][0]);

        $last = $fetch(['start' => '20']);
        self::assertCount(1, $last->data);
        self::assertStringContainsString('Body [1]', $last->data[0][0]);
        self::assertStringNotContainsString('message-compose', $last->data[0][0]);

        $match = $fetch(['search' => ['value' => 'body [1]']]);
        self::assertSame(1, $match->recordsFiltered);
        self::assertStringContainsString('Body [1]', $match->data[0][0]);
        self::assertSame(0, $fetch(['search' => ['value' => 'Body [22]']])->recordsFiltered);
        self::assertSame(1, $fetch(['search' => ['value' => 'visitor']])->recordsFiltered);
        self::assertSame(20, $fetch(['search' => ['value' => 'Smith']])->recordsFiltered);
        self::assertSame(1, $fetch(['search' => ['value' => 'Subject 21']])->recordsFiltered);

        $sorted = $fetch(['order' => [['column' => '2', 'dir' => 'desc']]]);
        self::assertStringContainsString('visitor@example.org', $sorted->data[0][2]);

        $other->setPreference(UserInterface::PREF_CONTACT_METHOD, ContactMethod::None->value);
        $disabled = $fetch([]);
        self::assertStringNotContainsString('message-compose', $disabled->data[0][0]);
        self::assertStringContainsString('name="message_id" value="21"', $disabled->data[0][0]);

        $controller->post($tree, 22);
        self::assertSame(1, DB::query(table: 'message')->whereEqual('user_id', $other->id())->count());
        $controller->post($tree, 1);
        self::assertSame(20, $fetch([])->recordsTotal);

        $this->expectException(HttpBadRequestException::class);
        $fetch(['length' => '-1']);
    }

    public function testMyPagesLinksToInboxWithoutBlock(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('family', 'Family');
        $user = (new UserService(new SystemClock()))->create('recipient', 'Recipient', 'recipient@example.org', 'secret');
        Auth::login($user);
        self::createRequest(attributes: ['tree' => $tree]);

        $menu = (new WebtreesTheme())->menuMyPages($tree);
        self::assertNotNull($menu);
        self::assertContains(route(Messages::class, ['tree' => $tree]), array_map(static fn (Menu $item): string => $item->getLink(), $menu->getSubmenus()));
    }
}
