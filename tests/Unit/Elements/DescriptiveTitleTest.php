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
use Fisharebest\Webtrees\Elements\DescriptiveTitle;
use Fisharebest\Webtrees\Report\AbstractElement;

#[CoversClass(AbstractElement::class)]
#[CoversClass(DescriptiveTitle::class)]
class DescriptiveTitleTest extends AbstractElementTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        self::$element = new DescriptiveTitle('label');
    }

    public function testCanonical(): void
    {
        self::assertSame('Foo  bAr  baZ', self::$element->canonical('Foo  bAr  baZ'));
        self::assertSame('  Foo  bAr  baZ  ', self::$element->canonical("\t Foo\t bAr \tbaZ\t "));
        self::assertSame("Foo \n\n bAr \n baZ", self::$element->canonical("\nFoo \n\r bAr \r\n baZ\r"));
    }

    public function testEditTextAreaPreservesLeadingNewline(): void
    {
        $element = new DescriptiveTitle('label');

        self::assertSame(
            '<textarea class="form-control" id="id" name="name" rows="3" dir="auto">' . "\n\n" . 'text</textarea>',
            $element->editTextArea('id', 'name', "\ntext")
        );
    }
}
