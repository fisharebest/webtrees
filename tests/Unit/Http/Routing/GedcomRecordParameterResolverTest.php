<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2027 webtrees development team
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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Routing;

use Fisharebest\Webtrees\Contracts\GedcomRecordFactoryInterface;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Routing\GedcomRecordParameterResolver;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(GedcomRecordParameterResolver::class)]
class GedcomRecordParameterResolverTest extends TestCase
{
    public function testCustomRecordTypeUsesRegisteredFactoryAndChecksPrivacy(): void
    {
        $tree     = self::createStub(Tree::class);
        $resolver = new GedcomRecordParameterResolver();
        $custom   = self::createStub(Individual::class);
        $custom->method('canShow')->willReturn(true, false);

        $factory = self::createStub(GedcomRecordFactoryInterface::class);
        $factory->method('make')->willReturn($custom);
        $original = Registry::gedcomRecordFactory();
        Registry::gedcomRecordFactory($factory);

        try {
            self::assertSame($custom, $resolver->deserialize('I1', $custom::class, ['tree' => $tree]));

            $this->expectException(HttpForbiddenException::class);
            $resolver->deserialize('I1', $custom::class, ['tree' => $tree]);
        } finally {
            Registry::gedcomRecordFactory($original);
        }
    }

    public function testWrongRecordTypeIsNotFound(): void
    {
        $tree    = self::createStub(Tree::class);
        $custom  = self::createStub(Individual::class);
        $factory = self::createStub(GedcomRecordFactoryInterface::class);
        $factory->method('make')->willReturn(new Individual('I2', '0 @I2@ INDI', null, $tree));
        $original = Registry::gedcomRecordFactory();
        Registry::gedcomRecordFactory($factory);

        try {
            $this->expectException(HttpNotFoundException::class);
            (new GedcomRecordParameterResolver())->deserialize('I2', $custom::class, ['tree' => $tree]);
        } finally {
            Registry::gedcomRecordFactory($original);
        }
    }
}
