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

namespace Fisharebest\Webtrees\Tests\Unit\Census;

use Fisharebest\Webtrees\Census\CensusColumnInterface;
use Fisharebest\Webtrees\Census\CensusInterface;
use Fisharebest\Webtrees\Tests\TestCase;

use function array_map;

abstract class AbstractCensusTestCase extends TestCase
{
    /**
     * @param list<array{class-string<CensusColumnInterface>, string, string}> $expected
     */
    protected static function assertCensusColumns(CensusInterface $census, array $expected): void
    {
        $actual = array_map(static fn (CensusColumnInterface $column): array => [
            $column::class,
            $column->abbreviation(),
            $column->title(),
        ], $census->columns());

        self::assertSame($expected, $actual);
    }
}
