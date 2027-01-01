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

namespace Fisharebest\Webtrees\Http\Controllers;

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\ContactMethod;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;

use function e;
use function redirect;
use function route;

final class Message
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private UserService $user_service,
        private MessageService $message_service,
    ) {
    }

    public function get(
        Tree $tree,
        string $to,
        string $body = '',
        string $subject = '',
        LocalUrl|null $url = null,
    ): ResponseInterface {
        return $this->viewResponse('message-page', [
            'body'    => $body,
            'from'    => $this->user,
            'subject' => $subject,
            'title'   => I18N::translate('Send a message'),
            'to'      => $this->recipient($to),
            'tree'    => $tree,
            'url'     => $url->value ?? route(HomePage::class),
        ]);
    }

    public function post(
        ServerRequestInterface $request,
        UriInterface $base_url,
        Tree $tree,
        string $to,
        string $body,
        string $subject,
        LocalUrl|null $url = null,
    ): ResponseInterface {
        $to_user = $this->recipient($to);

        if ($body !== '' && $subject !== '') {
            $ip         = (new RequestAttributes($request))->string('client-ip');
            $return_url = $url->value ?? (string) $base_url;

            if ($this->message_service->deliverMessage($this->user, $to_user, $subject, $body, $return_url, $ip)) {
                FlashMessages::addMessage(I18N::translate('The message was successfully sent to %s.', e($to_user->realName())), 'success');

                return redirect($return_url);
            }

            FlashMessages::addMessage(I18N::translate('The message was not sent.'), 'danger');
        }

        return redirect(route(Message::class, [
            'body'    => $body,
            'subject' => $subject,
            'to'      => $to,
            'tree'    => $tree,
            'url'     => $url,
        ]));
    }

    private function recipient(string $to): UserInterface
    {
        $recipient = $this->user_service->findByUserName($to);

        if ($recipient === null || ContactMethod::fromUser($recipient)->isNotContactable()) {
            throw new HttpForbiddenException();
        }

        return $recipient;
    }
}
