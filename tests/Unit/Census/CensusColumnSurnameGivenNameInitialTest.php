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

use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Census\AbstractCensusColumn;
use Fisharebest\Webtrees\Census\CensusColumnSurnameGivenNameInitial;
use Fisharebest\Webtrees\Census\CensusInterface;

#[CoversClass(CensusColumnSurnameGivenNameInitial::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusColumnSurnameGivenNameInitialTest extends TestCase
{
    public function testOneGivenName(): void
    {
        $individual = self::createStub(Individual::class);
        $individual->method('getAllNames')->willReturn([
            [
                'givn' => 'Joe',
                'surname' => 'Sixpack',
            ],
        ]);
        $individual->method('spouseFamilies')->willReturn(new Collection());

        $census = self::createStub(CensusInterface::class);
        $census->method('censusDate')->willReturn('');

        $column = new CensusColumnSurnameGivenNameInitial($census, '', '');

        self::assertSame('Sixpack, Joe', $column->generate($individual, $individual));
    }

    public function testMultipleGivenNames(): void
    {
        $individual = self::createStub(Individual::class);
        $individual->method('getAllNames')->willReturn([
            [
                'givn' => 'Joe Fred',
                'surname' => 'Sixpack',
            ],
        ]);
        $individual->method('spouseFamilies')->willReturn(new Collection());

        $census = self::createStub(CensusInterface::class);
        $census->method('censusDate')->willReturn('');

        $column = new CensusColumnSurnameGivenNameInitial($census, '', '');

        self::assertSame('Sixpack, Joe F', $column->generate($individual, $individual));
    }

    public function testInitialIsNotAscii(): void
    {
        $individual = self::createStub(Individual::class);
        $individual->method('getAllNames')->willReturn([
            [
                'givn' => 'Jean Émile',
                'surname' => 'Lefèvre',
            ],
        ]);
        $individual->method('spouseFamilies')->willReturn(new Collection());

        $census = self::createStub(CensusInterface::class);
        $census->method('censusDate')->willReturn('');

        $column = new CensusColumnSurnameGivenNameInitial($census, '', '');

        self::assertSame('Lefèvre, Jean É', $column->generate($individual, $individual));
    }
}
