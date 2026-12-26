<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2025 webtrees development team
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

use Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException;

/**
 * @covers \Fisharebest\Webtrees\Auth
 */
class AuthTest extends TestCase
{
    public function testReadAccessDoesNotGrantEditAccessToASource(): void
    {
        $source = self::createStub(Source::class);
        $source->method('canShow')->willReturn(true);
        $source->method('canEdit')->willReturn(false);

        self::assertSame($source, Auth::checkSourceAccess($source));

        $this->expectException(HttpAccessDeniedException::class);
        Auth::checkSourceAccess($source, true);
    }
}
