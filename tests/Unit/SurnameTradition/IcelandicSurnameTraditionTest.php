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

namespace Fisharebest\Webtrees\Tests\Unit\SurnameTradition;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\SurnameTradition\IcelandicSurnameTradition;
use Fisharebest\Webtrees\SurnameTradition\SurnameTraditionInterface;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(IcelandicSurnameTradition::class)]
class IcelandicSurnameTraditionTest extends TestCase
{
    private SurnameTraditionInterface $surname_tradition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->surname_tradition = new IcelandicSurnameTradition();
    }

    private function individual(string $name): Individual
    {
        $fact = self::createStub(Fact::class);
        $fact->method('value')->willReturn($name);

        $individual = self::createStub(Individual::class);
        $individual->method('facts')->willReturn(new Collection([$fact]));

        return $individual;
    }

    /** @return list<array{string, string, string}> */
    public static function patronyms(): array
    {
        return [
            ['Jón Einar /Pálsson/', 'Jónsson', 'Jónsdóttir'],
            ['Ragnar', 'Ragnarsson', 'Ragnarsdóttir'],
            ['Sturla', 'Sturluson', 'Sturludóttir'],
            ['Helgi', 'Helgason', 'Helgadóttir'],
            ['Páll', 'Pálsson', 'Pálsdóttir'],
            ['Sveinn', 'Sveinsson', 'Sveinsdóttir'],
            ['Gils', 'Gilsson', 'Gilsdóttir'],
            ['Finnur', 'Finnsson', 'Finnsdóttir'],
            ['Sigurður', 'Sigurðsson', 'Sigurðsdóttir'],
            ['Þórður', 'Þórðarson', 'Þórðardóttir'],
        ];
    }

    public function testNewChildNames(): void
    {
        $blank  = ["1 NAME\n2 TYPE BIRTH"];
        $mother = $this->individual('Anna /Eiríksdóttir/');

        self::assertSame($blank, $this->surname_tradition->newChildNames(null, $mother, Sex::Male));
        self::assertSame($blank, $this->surname_tradition->newChildNames($this->individual('Unknown'), $mother, Sex::Female));
        self::assertSame($blank, $this->surname_tradition->newChildNames($this->individual('Jón'), $mother, Sex::Unknown));
    }

    public function testNewFatherNames(): void
    {
        foreach (['Jón /Sveinsson/', 'Anna /Sveinsdóttir/', 'Anna Sveinsdottir'] as $name) {
            self::assertSame(
                ["1 NAME Sveinn\n2 TYPE BIRTH\n2 GIVN Sveinn"],
                $this->surname_tradition->newParentNames($this->individual($name), Sex::Male)
            );
        }
    }

    public function testNewFatherNamesWithAlternativePatronymStem(): void
    {
        self::assertSame(
            ["1 NAME Sigurður\n2 TYPE BIRTH\n2 GIVN Sigurður"],
            $this->surname_tradition->newParentNames($this->individual('Anna /Sigurðsdóttir/'), Sex::Male)
        );

        // Both Sigurð and Sigurður have the genitive Sigurðar.
        self::assertSame(
            ["1 NAME\n2 TYPE BIRTH"],
            $this->surname_tradition->newParentNames($this->individual('Anna /Sigurðardóttir/'), Sex::Male)
        );
    }

    public function testNewMotherNames(): void
    {
        foreach (['Jón /Önnuson/', 'Eva /Önnudóttir/'] as $name) {
            self::assertSame(
                ["1 NAME Anna\n2 TYPE BIRTH\n2 GIVN Anna"],
                $this->surname_tradition->newParentNames($this->individual($name), Sex::Female)
            );
        }
    }

    public function testNewParentNames(): void
    {
        $blank = ["1 NAME\n2 TYPE BIRTH"];

        self::assertSame($blank, $this->surname_tradition->newParentNames($this->individual('Anna /Jónsdóttir/'), Sex::Female));
        self::assertSame($blank, $this->surname_tradition->newParentNames($this->individual('Jón Einarsson'), Sex::Unknown));
        self::assertSame($blank, $this->surname_tradition->newParentNames($this->individual('Jón /Finnsson/'), Sex::Male));
        self::assertSame($blank, $this->surname_tradition->newParentNames($this->individual('Jón /Unknownson/'), Sex::Male));
    }

    #[DataProvider('patronyms')]
    public function testNewSonAndDaughterNames(string $father_name, string $son, string $daughter): void
    {
        $father = $this->individual($father_name);

        self::assertSame(
            ["1 NAME /$son/\n2 TYPE BIRTH\n2 SURN $son"],
            $this->surname_tradition->newChildNames($father, null, Sex::Male)
        );
        self::assertSame(
            ["1 NAME /$daughter/\n2 TYPE BIRTH\n2 SURN $daughter"],
            $this->surname_tradition->newChildNames($father, null, Sex::Female)
        );
    }

    public function testNewSpouseNames(): void
    {
        $individual = $this->individual('Jon Einarsson');

        self::assertSame(
            ["1 NAME\n2 TYPE BIRTH"],
            $this->surname_tradition->newSpouseNames($individual, Sex::Male)
        );

        self::assertSame(
            ["1 NAME\n2 TYPE BIRTH"],
            $this->surname_tradition->newSpouseNames($individual, Sex::Female)
        );

        self::assertSame(
            ["1 NAME\n2 TYPE BIRTH"],
            $this->surname_tradition->newSpouseNames($individual, Sex::Unknown)
        );
    }

    public function testSurnames(): void
    {
        self::assertSame('', $this->surname_tradition->defaultName());
    }
}
