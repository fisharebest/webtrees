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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\DatatablesRequest;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function view;

final class MessagesData
{
    public function __construct(
        private readonly UserInterface $user,
        private readonly DatatablesService $datatables_service,
        private readonly MessageService $message_service,
    ) {
    }

    /**
     * @param array<mixed> $search
     * @param array<mixed> $order
     */
    public function post(
        Tree $tree,
        int $length,
        int $message_id = 0,
        int $draw = 0,
        int $start = 0,
        array $search = [],
        array $order = [],
    ): ResponseInterface {
        (new Validate())->between($length, 1, 100, 'length');

        return $this->datatables_service->handleQuery(
            new DatatablesRequest($draw, $start, $length, $search, $order),
            $this->message_service->messagesQuery($this->user),
            ['sender', 'u.real_name', 'legacy.real_name', 'legacy.email', 'subject', 'body'],
            ['subject', 'created', DB::coalesce(DB::column('u.real_name'), DB::column('legacy.real_name'), DB::column('sender'))],
            static function (object $message) use ($tree, $message_id): array {
                $user = $message->user_id === null ? null : User::rowMapper()($message);

                return [
                    view('message-subject', [
                        'expanded' => (int) $message->message_id === $message_id,
                        'message'  => $message,
                        'tree'     => $tree,
                        'user'     => $user,
                    ]),
                    view('components/datetime', ['timestamp' => Registry::timestampFactory()->fromString($message->created)]),
                    view('message-sender', ['user' => $user, 'sender' => $message->sender]),
                ];
            },
            [DB::descending('message_id')],
        );
    }
}
