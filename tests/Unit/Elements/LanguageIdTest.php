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

namespace Fisharebest\Webtrees\Tests\Unit\Elements;

use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Elements\LanguageId;
use Fisharebest\Webtrees\Report\Element;

#[CoversClass(Element::class)]
#[CoversClass(LanguageId::class)]
class LanguageIdTest extends AbstractElementTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        static::$element = new LanguageId('label');
    }

    public function testCanonical(): void
    {
        self::assertSame('ENGLISH', self::$element->canonical("\t English\t "));
        self::assertSame('KLINGON', self::$element->canonical('kLiNgOn'));
        self::assertSame('ANGLO-SAXON', self::$element->canonical('anglo-saxon'));
        self::assertSame('CATALAN_SPN', self::$element->canonical('CATALAN_SPN'));
    }

    public function testValuesKeepAccentedLetters(): void
    {
        $values = self::$element->values();

        self::assertSame('Ænglisc', $values['ANGLO-SAXON']);
        self::assertSame('català', $values['CATALAN']);
        self::assertSame('català', $values['CATALAN_SPN']);
        self::assertSame('føroyskt', $values['FAROESE']);
        self::assertSame('íslenska', $values['ICELANDIC']);
        self::assertSame('português', $values['PORTUGUESE']);
        self::assertSame('română', $values['ROMANIAN']);
        self::assertSame('español', $values['SPANISH']);
        self::assertSame('Türkçe', $values['TURKISH']);
    }
}
