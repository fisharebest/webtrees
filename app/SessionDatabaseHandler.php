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

namespace Fisharebest\Webtrees;

use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use SessionHandlerInterface;

/**
 * Session handling - stores sessions in the database.
 */
class SessionDatabaseHandler implements SessionHandlerInterface
{
    private object|null $row = null;

    public function __construct(
        private readonly ServerRequestInterface $request,
        private readonly ClockInterface $clock,
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        $this->row = DB::query()
            ->select('*')
            ->from('session')
            ->whereEqual('session_id', $id)
            ->first();

        return $this->row->session_data ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $ip_address = (new RequestAttributes($this->request))->string('client-ip');
        $user_id    = (int) Auth::id();
        $now        = $this->clock->now()->format('Y-m-d H:i:s');

        if ($this->row === null) {
            DB::query(table: 'session')->insert(values: [
                'session_id'   => $id,
                'session_time' => $now,
                'user_id'      => $user_id,
                'ip_address'   => $ip_address,
                'session_data' => $data,
            ]);
        } else {
            $updates = [];

            // The user ID can change if we masquerade as another user.
            if ((int) $this->row->user_id !== $user_id) {
                $updates['user_id'] = $user_id;
            }

            if ($this->row->ip_address !== $ip_address) {
                $updates['ip_address'] = $ip_address;
            }

            if ($this->row->session_data !== $data) {
                $updates['session_data'] = $data;
            }

            // Only update session once a minute to reduce contention on the session table.
            $one_minute_ago = $this->clock->now()->modify('-60 seconds')->format('Y-m-d H:i:s');

            if ($one_minute_ago > $this->row->session_time) {
                $updates['session_time'] = $now;
            }

            if ($updates !== []) {
                DB::query(table: 'session')
                    ->whereEqual('session_id', $id)
                    ->update($updates);
            }
        }

        return true;
    }

    public function destroy(string $id): bool
    {
        DB::query(table: 'session')
            ->whereEqual('session_id', $id)
            ->delete();

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        return DB::query(table: 'session')
            ->whereLessThan('session_time', $this->clock->now()->modify('-' . $max_lifetime . ' seconds')->format('Y-m-d H:i:s'))
            ->delete();
    }


    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- required by SessionHandlerInterface since PHP8.6
    public function create_sid(): string
    {
        return session_create_id();
    }

    public function validateId(string $id): bool
    {
        return DB::query()
            ->select('*')
            ->from('session')
            ->whereEqual('session_id', $id)
            ->exists();
    }
}
