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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Parameters;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(RequestAttributes::class)]
class RequestAttributesTest extends TestCase
{
    public function testMissingTreeIsOnlyAllowedWhenOptional(): void
    {
        $attributes = new RequestAttributes(self::createRequest(query: ['tree' => 'example']));

        self::assertNull($attributes->optionalTree());

        $this->expectException(HttpBadRequestException::class);
        $attributes->tree();
    }

    public function testOptionalTreeRejectsInvalidAttribute(): void
    {
        $attributes = new RequestAttributes(self::createRequest(attributes: ['tree' => 'example']));

        $this->expectException(HttpBadRequestException::class);
        $attributes->optionalTree();
    }

    #[TestWith(['I1', 'I1'])]
    #[TestWith(['bad xref', ''])]
    public function testOptionalXrefUsesOnlyTheCurrentRecord(string $xref, string $expected): void
    {
        $request = self::createRequest(query: ['xref' => 'I2']);

        self::assertSame('', (new RequestAttributes($request))->optionalXref());
        self::assertSame($expected, (new RequestAttributes($request->withAttribute('xref', $xref)))->optionalXref());
    }

    public function testTypedAttributesAreReadFromTheRequest(): void
    {
        $tree       = self::createStub(Tree::class);
        $request    = self::createRequest(attributes: ['tree' => $tree]);
        $attributes = new RequestAttributes($request);

        self::assertSame($request->getAttribute('base_url'), $attributes->baseUrl());
        self::assertSame($tree, $attributes->tree());
        self::assertSame($request->getAttribute('route'), $attributes->route());
        self::assertSame($request->getAttribute('user'), $attributes->user());
    }
}
