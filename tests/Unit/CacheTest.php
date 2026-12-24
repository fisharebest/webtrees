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

use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Cache;
use Fisharebest\Webtrees\Tests\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(Cache::class)]
class CacheTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(Cache::class));
    }

    public function testHasReportsOnlyItemsThatWereRemembered(): void
    {
        $cache = new Cache(new ArrayAdapter(0, false));

        self::assertFalse($cache->has('key'));

        $cache->remember('key', static fn (): string => 'value');

        self::assertTrue($cache->has('key'));
        self::assertFalse($cache->has('other key'));

        $cache->forget('key');

        self::assertFalse($cache->has('key'));
    }

    public function testHasDoesNotCreateTheItem(): void
    {
        $cache = new Cache(new ArrayAdapter(0, false));
        $calls = 0;

        self::assertFalse($cache->has('key'));

        $cache->remember('key', static function () use (&$calls): string {
            $calls++;

            return 'value';
        });

        self::assertSame(1, $calls);
    }

    public function testHasFindsAnItemThatWasRememberedAsNull(): void
    {
        $cache = new Cache(new ArrayAdapter(0, false));

        $cache->remember('key', static fn (): null => null);

        self::assertTrue($cache->has('key'));
    }
}
