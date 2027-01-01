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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\ContactMethod;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\Broadcast;
use Fisharebest\Webtrees\Http\Controllers\Contact;
use Fisharebest\Webtrees\Http\Controllers\Message;
use Fisharebest\Webtrees\Http\Controllers\MessageSelect;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\CaptchaService;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Services\RateLimitService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function route;

#[CoversClass(Broadcast::class)]
#[CoversClass(Contact::class)]
#[CoversClass(Message::class)]
#[CoversClass(MessageSelect::class)]
class MessageSelectTest extends TestCase
{
    private MessageService&MockObject $messages;
    private User&Stub $recipient;
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $this->tree = self::createStub(Tree::class);
        $this->tree->method('name')->willReturn('family');
        $this->recipient = self::createStub(User::class);
        $this->recipient->method('id')->willReturn(42);
        $users = self::createStub(UserService::class);
        $users->method('findByUserName')->willReturnMap([['recipient', $this->recipient]]);

        $this->messages = $this->createMock(MessageService::class);
        Registry::container()->set(UserInterface::class, new GuestUser());
        Registry::container()->set(UserService::class, $users);
        Registry::container()->set(MessageService::class, $this->messages);
    }

    /**
     * @param class-string $controller
     * @param array<string,string> $fields
     * @param array<string,string> $attributes
     */
    private function dispatch(string $controller, array $fields, array $attributes = []): ResponseInterface
    {
        $request = self::createRequest('POST', params: $fields, attributes: $attributes + ['tree' => $this->tree])
            ->withAttribute('route', new Route('/', $controller));

        return Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    /** @return array<string,array{string,string,string}> */
    public static function invalidBroadcasts(): array
    {
        return [
            'unknown group' => ['unknown', 'Subject', 'Body'],
            'empty subject' => ['all', '', 'Body'],
            'empty body'    => ['all', 'Subject', ''],
        ];
    }

    public function testBroadcastUsesRouteRecipientGroup(): void
    {
        $this->messages->method('recipientTypes')->willReturn(['never' => 'Never signed in', 'all' => 'All']);
        $this->messages->expects($this->once())->method('recipientUsers')->with('never')->willReturn(new Collection([$this->recipient]));
        $this->messages->expects($this->once())->method('deliverMessage')
            ->with(self::anything(), $this->recipient, 'Subject', 'Body', '', '127.0.0.1')
            ->willReturn(true);

        $this->dispatch(Broadcast::class, ['to' => 'all', 'subject' => 'Subject', 'body' => 'Body'], ['to' => 'never']);
    }

    public function testContactUsesVisitorDetailsAndRateLimit(): void
    {
        $captcha = self::createStub(CaptchaService::class);
        $captcha->method('isRobot')->willReturn(false);
        $email = self::createStub(EmailService::class);
        $email->method('isValidEmail')->willReturn(true);
        $limiter = $this->createMock(RateLimitService::class);
        $limiter->expects($this->once())->method('limitRateForUser')->with($this->recipient, 20, 1200, 'rate-limit-contact');
        Registry::container()->set(CaptchaService::class, $captcha);
        Registry::container()->set(EmailService::class, $email);
        Registry::container()->set(RateLimitService::class, $limiter);

        $this->messages->method('validContacts')->willReturn([$this->recipient]);
        $this->messages->expects($this->once())->method('deliverMessage')
            ->with(new GuestUser('visitor@example.org', 'Visitor'), $this->recipient, 'Subject', 'Body', 'https://webtrees.test', '127.0.0.1')
            ->willReturn(true);

        $response = $this->dispatch(Contact::class, [
            'to'         => 'recipient',
            'from_name'  => 'Visitor',
            'from_email' => 'visitor@example.org',
            'subject'    => 'Subject',
            'body'       => 'Body',
            'client-ip'  => '192.0.2.1',
            'base_url'   => 'https://example.org',
        ]);

        self::assertSame('https://webtrees.test', $response->getHeaderLine('Location'));
    }

    public function testExternalReturnUrlIsRejectedBeforeDelivery(): void
    {
        $this->messages->expects($this->never())->method('deliverMessage');
        $this->expectException(HttpBadRequestException::class);

        $this->dispatch(Message::class, ['to' => 'recipient', 'subject' => 'Subject', 'body' => 'Body', 'url' => 'https://example.org']);
    }

    #[DataProvider('invalidBroadcasts')]
    public function testInvalidBroadcast(string $to, string $subject, string $body): void
    {
        $this->messages->method('recipientTypes')->willReturn(['all' => 'All']);
        $this->messages->expects($this->never())->method('recipientUsers');
        $this->expectException(HttpBadRequestException::class);

        $this->dispatch(Broadcast::class, ['subject' => $subject, 'body' => $body], ['to' => $to]);
    }

    public function testMessageRespectsRecipientPreference(): void
    {
        $this->recipient->method('getPreference')->willReturn(ContactMethod::None->value);
        $this->messages->expects($this->never())->method('deliverMessage');
        $this->expectException(HttpForbiddenException::class);

        $this->dispatch(Message::class, ['to' => 'recipient', 'subject' => 'Subject', 'body' => 'Body']);
    }

    public function testMessageReturnsToInboxAfterDelivery(): void
    {
        $url = 'https://webtrees.test/inbox';
        $this->messages->expects($this->once())->method('deliverMessage')
            ->with(self::anything(), $this->recipient, 'Subject', 'Body', $url, '127.0.0.1')
            ->willReturn(true);

        $response = $this->dispatch(Message::class, ['to' => 'recipient', 'subject' => 'Subject', 'body' => 'Body', 'url' => $url]);

        self::assertSame($url, $response->getHeaderLine('Location'));
    }

    public function testSelectionPreservesDraftAndReturnUrl(): void
    {
        $fields = ['body' => 'Body', 'subject' => 'Subject', 'to' => 'recipient', 'url' => 'https://webtrees.test/inbox'];
        $this->messages->expects($this->never())->method('deliverMessage');

        $response = $this->dispatch(MessageSelect::class, $fields);

        self::assertSame(route(Message::class, $fields + ['tree' => $this->tree]), $response->getHeaderLine('Location'));
    }
}
