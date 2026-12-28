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

use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Module\OpenStreetMap;

#[CoversClass(OpenStreetMap::class)]
class OpenStreetMapTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(OpenStreetMap::class));
    }

    public function testExternalEndpoints(): void
    {
        $endpoints = (new OpenStreetMap())->externalEndpoints();

        self::assertNotEmpty($endpoints);

        foreach ($endpoints as $endpoint) {
            self::assertNotSame('', $endpoint->host);
            self::assertNotSame('', $endpoint->operator);
            self::assertMatchesRegularExpression('/^[A-Z]{2}$/', $endpoint->country);
            self::assertStringStartsWith('https://', $endpoint->privacyUrl);
        }
    }
}
