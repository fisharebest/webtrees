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

namespace Fisharebest\Webtrees\Tests\Unit;

use Fisharebest\Webtrees\Contracts\CacheFactoryInterface;
use Fisharebest\Webtrees\Services\UserService;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Fisharebest\Webtrees\Cache;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\User;

use function password_hash;
use function password_needs_rehash;

use const PASSWORD_BCRYPT;
use const PASSWORD_DEFAULT;

#[CoversClass(User::class)]
class UserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $cache_factory = self::createStub(CacheFactoryInterface::class);
        $cache_factory->method('array')->willReturn(new Cache(new NullAdapter()));
        Registry::cache($cache_factory);
    }

    public function testCheckPasswordRehashesWithoutRevokingSessions(): void
    {
        $user_service = new UserService(new \Fisharebest\Webtrees\Clock\SystemClock());
        $user         = $user_service->create('user', 'User', 'user@example.com', 'secret');
        $old_hash     = password_hash('secret', PASSWORD_BCRYPT, ['cost' => 4]);

        DB::query(table: 'user')
            ->whereEqual('user_id', $user->id())
            ->update(['password' => $old_hash]);

        foreach (['first', 'second'] as $session_id) {
            DB::query(table: 'session')->insert(values: [
                'session_id'   => $session_id,
                'session_time' => DB::now(),
                'user_id'      => $user->id(),
                'ip_address'   => '127.0.0.1',
                'session_data' => '',
            ]);
        }

        self::assertTrue(password_needs_rehash($old_hash, PASSWORD_DEFAULT));
        self::assertTrue($user->checkPassword('secret'));
        self::assertNotSame($old_hash, DB::query()->from('user')->whereEqual('user_id', $user->id())->value('password'));
        self::assertSame(2, DB::query()->from('session')->whereEqual('user_id', $user->id())->count());
    }

    public function testConstructor(): void
    {
        $user = new User(123, 'username', 'real name', 'email');

        self::assertSame(123, $user->id());
        self::assertSame('email', $user->email());
        self::assertSame('real name', $user->realName());
        self::assertSame('username', $user->userName());
    }

    public function testGettersAndSetters(): void
    {
        $user_service = new UserService(new \Fisharebest\Webtrees\Clock\SystemClock());
        $user         = $user_service->create('user', 'User', 'user@example.com', 'secret');

        self::assertSame(1, $user->id());

        self::assertSame('user', $user->userName());
        $user->setUserName('foo');
        self::assertSame('foo', $user->userName());

        self::assertSame('User', $user->realName());
        $user->setRealName('Foo');
        self::assertSame('Foo', $user->realName());

        self::assertSame('user@example.com', $user->email());
        $user->setEmail('foo@example.com');
        self::assertSame('foo@example.com', $user->email());

        self::assertTrue($user->checkPassword('secret'));
        $user->setPassword('letmein');
        self::assertTrue($user->checkPassword('letmein'));
    }

    public function testPreferences(): void
    {
        $user_service = new UserService(new \Fisharebest\Webtrees\Clock\SystemClock());
        $user         = $user_service->create('user', 'User', 'user@example.com', 'secret');

        self::assertSame('', $user->getPreference('foo'));
        $user->setPreference('foo', 'bar');
        self::assertSame('bar', $user->getPreference('foo'));

        $user->setPreference('foo', 'baz');
        self::assertSame('baz', $user->getPreference('foo'));
        self::assertSame('baz', DB::query()
            ->from('user_setting')
            ->whereEqual('user_id', $user->id())
            ->whereEqual('setting_name', 'foo')
            ->value('setting_value'));
        self::assertSame(1, DB::query()
            ->from('user_setting')
            ->whereEqual('user_id', $user->id())
            ->whereEqual('setting_name', 'foo')
            ->count());
    }
}
