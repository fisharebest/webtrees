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

namespace Fisharebest\Webtrees\Tests\Feature\Views;

use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Source;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

use function in_array;
use function substr;
use function substr_count;
use function view;

#[CoversNothing]
class FactDateTest extends TestCase
{
    /**
     * @return iterable<string,array{string,string,string,string}>
     */
    public static function recordedAges(): iterable
    {
        yield 'identical' => ['1 JAN 1930', '30y', '30 years', ''];
        yield 'more precise' => ['1 MAR 1930', '30y 2m', '30 years 2 months', '30 years'];
        yield 'within range' => ['BET 1943 AND 1947', '45y', '45 years', '43–47 years'];
        yield 'qualified' => ['1 JAN 1930', '<30y', '&lt;30 years', '30 years'];
        yield 'different units' => ['1 FEB 1900', '30d', '30 days', '1 month'];
        yield 'unbounded date' => ['BEF 1930', '29y', '29 years', ''];
    }

    /**
     * @return iterable<string,array{string}>
     */
    public static function tagsWithoutCalculatedAge(): iterable
    {
        yield 'birth' => ['BIRT'];
        yield 'creation' => ['_CREA'];
        yield 'research task' => ['_TODO'];
        yield 'LDS baptism' => ['BAPL'];
        yield 'LDS confirmation' => ['CONL'];
        yield 'LDS endowment' => ['ENDL'];
        yield 'LDS child sealing' => ['SLGC'];
    }

    public function testAgeBeforeBurialIsStillShown(): void
    {
        $individual = $this->individual("1 BURI\n2 DATE 1 JAN 1950");
        $fact       = new Fact("1 RESI\n2 DATE 1 JAN 1949", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringContainsString('(aged 49 years)', $html);
    }

    public function testBurialWithoutDeathDateShowsOnlyRecordedAge(): void
    {
        $individual = $this->individual("1 BURI\n2 DATE 1 JAN 1950");
        $fact       = new Fact("1 BURI\n2 DATE 1 JAN 1950\n2 AGE 49y", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringContainsString('49 years', $html);
        self::assertStringNotContainsString('50 years', $html);
        self::assertStringNotContainsString('date of death', $html);
    }

    #[DataProvider('tagsWithoutCalculatedAge')]
    public function testExcludedIndividualFactsDoNotShowCalculatedAge(string $tag): void
    {
        $individual = $this->individual();
        $fact       = new Fact("1 " . $tag . "\n2 DATE 1 JAN 1930", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringNotContainsString('<span class="age">', $html);
    }

    public function testFamilyAgesAreKeptSeparateWhenLabelsMatch(): void
    {
        $first  = $this->individual();
        $second = $this->individual();
        $family = self::createStub(Family::class);
        $family->method('tag')->willReturn('FAM');
        $family->method('husband')->willReturn($first);
        $family->method('wife')->willReturn($second);
        $family->method('tree')->willReturn(self::createStub(Tree::class));
        $fact = new Fact("1 MARR\n2 DATE 1 JAN 1930\n2 HUSB\n3 AGE 29y\n2 WIFE\n3 AGE 30y", $family, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $family, 'time' => false]);

        self::assertStringContainsString('29 years (aged 30 years)', $html);
        self::assertStringContainsString('<span class="age">30 years</span>', $html);

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $second, 'time' => false]);

        self::assertStringNotContainsString('(aged ', $html);
    }

    public function testFamilyLdsSealingDoesNotShowCalculatedAges(): void
    {
        $husband = $this->individual();
        $family  = self::createStub(Family::class);
        $family->method('tag')->willReturn('FAM');
        $family->method('husband')->willReturn($husband);
        $family->method('tree')->willReturn(self::createStub(Tree::class));
        $fact = new Fact("1 SLGS\n2 DATE 1 JAN 1930\n2 HUSB\n3 AGE 30y", $family, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $family, 'time' => false]);

        self::assertStringContainsString('<span class="age">30', $html);
        self::assertStringNotContainsString('(aged ', $html);
    }

    public function testIndividualEventOnDateOfDeathShowsDateInsteadOfAge(): void
    {
        $individual = $this->individual("1 DEAT\n2 DATE 1 JAN 1950");
        $fact       = new Fact("1 BURI\n2 DATE 1 JAN 1950", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringContainsString('(on the date of death)', $html);
        self::assertStringNotContainsString('(aged ', $html);
    }

    public function testOrdinaryIndividualFactShowsCalculatedAge(): void
    {
        $individual = $this->individual();
        $fact       = new Fact("1 OCCU\n2 DATE 1 JAN 1930", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringContainsString('(aged 30', $html);
    }

    public function testPosthumousFamilyFactWarnsOnlyAboutTheEvent(): void
    {
        $family = self::createStub(Family::class);
        $family->method('tag')->willReturn('FAM');
        $family->method('husband')->willReturn($this->individual("1 DEAT\n2 DATE 1 JAN 1950"));
        $family->method('tree')->willReturn(self::createStub(Tree::class));
        $fact = new Fact("1 MARR\n2 DATE 1 JAN 2100", $family, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $family, 'time' => false]);

        self::assertStringContainsString('150 years after death', $html);
        self::assertSame(1, substr_count($html, view('icons/warning')));
    }

    public function testPosthumousIndividualFactDoesNotWarnAboutElapsedYears(): void
    {
        $individual = $this->individual("1 DEAT\n2 DATE 1 JAN 1950");
        $fact       = new Fact("1 EVEN\n2 DATE 1 JAN 2100", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringContainsString('(150 years after death)', $html);
        self::assertStringNotContainsString(view('icons/warning'), $html);
    }

    public function testPosthumousLdsFactDoesNotShowTimeAfterDeath(): void
    {
        $individual = $this->individual("1 DEAT\n2 DATE 1 JAN 1950");
        $fact = new Fact("1 SLGC\n2 DATE 1 JAN 1960", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringNotContainsString('after death', $html);
        self::assertStringNotContainsString('<span class="age">', $html);
    }

    public function testProbateAfterCremationWithUndatedDeathShowsNoAgeOrInterval(): void
    {
        $individual = $this->individual('1 DEAT Y', "1 CREM\n2 DATE 1 JAN 1950");
        $fact       = new Fact("1 PROB\n2 DATE 1 JAN 1951", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringNotContainsString('<span class="age">', $html);
    }

    #[DataProvider('recordedAges')]
    public function testRecordedAgeOnlySuppressesIdenticalText(string $date, string $recorded, string $formatted, string $calculated): void
    {
        $individual = $this->individual();
        $fact       = new Fact("1 OCCU\n2 DATE " . $date . "\n2 AGE " . $recorded, $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringContainsString('<span class="age">' . $formatted . '</span>', $html);
        if ($calculated === '') {
            self::assertStringNotContainsString('(aged ', $html);
        } else {
            self::assertStringContainsString('(aged ' . $calculated . ')', $html);
        }
    }

    public function testRecordedAgePreservesWarningWithoutRepeatingAge(): void
    {
        $individual = $this->individual();
        $fact       = new Fact("1 DEAT\n2 DATE 1 JAN 2050\n2 AGE 150y", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertSame(1, substr_count($html, '150 years'));
        self::assertStringContainsString(view('icons/warning'), $html);
    }

    public function testRecordedAgeRemainsVisibleForExcludedFact(): void
    {
        $individual = $this->individual();
        $fact       = new Fact("1 BAPL\n2 DATE 1 JAN 1930\n2 AGE 30y", $individual, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $individual, 'time' => false]);

        self::assertStringContainsString('<span class="age">30', $html);
    }

    public function testSourceDateDisplaysWithoutAnAge(): void
    {
        $source = self::createStub(Source::class);
        $source->method('tag')->willReturn('SOUR');
        $fact = new Fact("1 EVEN\n2 DATE 1 JAN 1930", $source, '');

        $html = view('fact-date', ['cal_link' => false, 'fact' => $fact, 'record' => $source, 'time' => false]);

        self::assertStringContainsString('1930', $html);
        self::assertStringNotContainsString('<span class="age">', $html);
    }

    private function individual(string ...$death_events): Individual
    {
        $individual = self::createStub(Individual::class);
        $individual->method('tag')->willReturn('INDI');
        $individual->method('tree')->willReturn(self::createStub(Tree::class));
        $individual->method('getBirthDate')->willReturn(new Date('1 JAN 1900'));
        $facts = new Collection();
        foreach ($death_events as $gedcom) {
            $facts->push(new Fact($gedcom, $individual, ''));
        }
        $individual->method('facts')->willReturnCallback(static fn (array $tags): Collection => $facts->filter(
            static fn (Fact $fact): bool => in_array(substr($fact->tag(), 5), $tags, true)
        ));
        $individual->method('sex')->willReturn(Sex::Male);
        $individual->method('isDead')->willReturn($death_events !== []);

        return $individual;
    }
}
