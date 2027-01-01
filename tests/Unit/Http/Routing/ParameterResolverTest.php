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

use Fisharebest\Webtrees\Enums\Weekday;
use Fisharebest\Webtrees\Http\Routing\ParameterResolver;
use Fisharebest\Webtrees\Http\Routing\ScalarParameterResolver;
use Fisharebest\Webtrees\Services\TreeService;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ParameterResolver::class)]
class ParameterResolverTest extends TestCase
{
    public function testFloatRoundTripPreservesFractionalCoordinates(): void
    {
        $scalar = new ScalarParameterResolver();
        $resolver = new ParameterResolver([$scalar]);

        foreach ([$scalar, $resolver] as $converter) {
            $latitude = $converter->deserialize('-33.875', 'float');
            self::assertSame(-33.875, $converter->serialize($latitude));
        }
    }

    public function testFormArraysAreNotDeserializedFromStrings(): void
    {
        $resolver = ParameterResolver::withDefaults(self::createStub(TreeService::class));
        self::assertFalse($resolver->supports('array'));

        $this->expectException(LogicException::class);
        $resolver->deserialize('[]', 'array');
    }

    public function testSerializationPreservesNativeValuesAndResolvesObjects(): void
    {
        $resolver = ParameterResolver::withDefaults(self::createStub(TreeService::class));

        self::assertSame('0', $resolver->serialize('0'));
        self::assertSame(['0'], $resolver->serialize(['0']));
        self::assertSame(0, $resolver->serialize(Weekday::Sunday));
    }

    public function testUnsupportedObjectCannotBeSerialized(): void
    {
        $resolver = ParameterResolver::withDefaults(self::createStub(TreeService::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(stdClass::class);
        $resolver->serialize(new stdClass());
    }
}
