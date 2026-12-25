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
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Census\AbstractCensusColumn;
use Fisharebest\Webtrees\Census\CensusColumnGivenNameInitial;
use Fisharebest\Webtrees\Census\CensusInterface;

#[CoversClass(CensusColumnGivenNameInitial::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusColumnGivenNameInitialTest extends TestCase
{
    public function testOneGivenName(): void
    {
        $individual = self::createStub(Individual::class);
        $individual->method('getAllNames')->willReturn([['givn' => 'Joe']]);

        $census = self::createStub(CensusInterface::class);

        $column = new CensusColumnGivenNameInitial($census, '', '');

        self::assertSame('Joe', $column->generate($individual, $individual));
    }

    public function testMultipleGivenNames(): void
    {
        $individual = self::createStub(Individual::class);
        $individual->method('getAllNames')->willReturn([['givn' => 'Joe Fred']]);

        $census = self::createStub(CensusInterface::class);

        $column = new CensusColumnGivenNameInitial($census, '', '');

        self::assertSame('Joe F', $column->generate($individual, $individual));
    }

    public function testInitialIsNotAscii(): void
    {
        $individual = self::createStub(Individual::class);
        $individual->method('getAllNames')->willReturn([['givn' => 'Jean Émile']]);

        $census = self::createStub(CensusInterface::class);

        $column = new CensusColumnGivenNameInitial($census, '', '');

        self::assertSame('Jean É', $column->generate($individual, $individual));
    }

    public function testNoName(): void
    {
        $individual = self::createStub(Individual::class);
        $individual->method('getAllNames')->willReturn([]);

        $census = self::createStub(CensusInterface::class);

        $column = new CensusColumnGivenNameInitial($census, '', '');

        self::assertSame('', $column->generate($individual, $individual));
    }
}
