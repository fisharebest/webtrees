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

use Fisharebest\Webtrees\Surname;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Surname::class)]
class SurnameTest extends TestCase
{
    public function testAbsentAndUnknownAreDistinct(): void
    {
        $absent  = Surname::fromNormalizedName(Surname::normalizeName('Jón Einarsson'), '');
        $unknown = Surname::fromNormalizedName(Surname::normalizeName('John //'), '');
        $partial = Surname::fromNormalizedName(Surname::normalizeName('Juan /Pérez/ //'), '');

        self::assertTrue($absent->isAbsent());
        self::assertFalse($unknown->isAbsent());
        self::assertSame(['@N.N.'], $unknown->components);
        self::assertSame(['Pérez', '@N.N.'], $partial->components);
    }

    /** @param list<string> $components */
    #[TestWith(['Jean /Vasquez/ y /Cortes/', '', 'Vasquez y Cortes', ['Vasquez', 'Cortes']])]
    #[TestWith(['Jo /Smith-Jones/', '', 'Smith-Jones', ['Smith-Jones']])]
    #[TestWith(['Jo /Smith-Jones/', 'Smith, Jones', 'Smith-Jones', ['Smith', 'Jones']])]
    #[TestWith(['Jan /van der Groot/', '', 'van der Groot', ['Groot']])]
    #[TestWith(['Robert /de Gliderow/', 'CLITHEROW', 'de Gliderow', ['CLITHEROW']])]
    #[TestWith(['John /McDonald', '', 'McDonald', ['MacDonald']])]
    public function testRecordedFormAndIndexComponents(string $name, string $surn, string $display, array $components): void
    {
        $surname = Surname::fromNormalizedName(Surname::normalizeName($name), $surn);

        self::assertSame($display, $surname->display);
        self::assertSame($components, $surname->components);
    }
}
