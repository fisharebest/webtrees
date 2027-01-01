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
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function e;
use function redirect;
use function route;

final class Broadcast
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private MessageService $message_service,
        private Validate $validate,
    ) {
    }

    public function get(string $to): ResponseInterface
    {
        $recipient_types = $this->message_service->recipientTypes();
        $this->validate->inArrayKeys($to, $recipient_types, 'to');

        $title = $recipient_types[$to];

        $this->layout = 'layouts/administration';

        return $this->viewResponse('admin/broadcast', [
            'from'       => $this->user,
            'title'      => $title,
            'to'         => $to,
            'recipients' => $this->message_service->recipientUsers($to),
        ]);
    }

    public function post(
        ServerRequestInterface $request,
        string $to,
        string $body,
        string $subject,
    ): ResponseInterface {
        $this->validate->inArrayKeys($to, $this->message_service->recipientTypes(), 'to');
        $this->validate->notEmpty($body, 'body');
        $this->validate->notEmpty($subject, 'subject');

        $ip = (new RequestAttributes($request))->string('client-ip');

        foreach ($this->message_service->recipientUsers($to) as $to_user) {
            if ($this->message_service->deliverMessage($this->user, $to_user, $subject, $body, '', $ip)) {
                FlashMessages::addMessage(
                    I18N::translate('The message was successfully sent to %s.', e($to_user->realName())),
                    'success'
                );
            } else {
                FlashMessages::addMessage(
                    I18N::translate('The message was not sent to %s.', e($to_user->realName())),
                    'danger'
                );
            }
        }

        return redirect(route(ControlPanel::class));
    }
}
