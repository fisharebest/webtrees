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
 * You should have received a copy of the GNU General Public License along
 * with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Services\AgeAtEventService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AgeAtEventService::class)]
class AgeAtEventServiceTest extends TestCase
{
    public function testDeathTakesPrecedenceOverBurial(): void
    {
        $person = self::createStub(Individual::class);
        $person->method('tag')->willReturn('INDI');
        $person->method('sex')->willReturn(Sex::Unknown);
        $person->method('getBirthDate')->willReturn(new Date('1 JAN 1900'));
        $death  = new Fact("1 DEAT\n2 DATE 1 JAN 1950", $person, '');
        $burial = new Fact("1 BURI\n2 DATE 3 JAN 1950", $person, '');
        $person->method('facts')->willReturn(new Collection([$burial, $death]));

        $service = new AgeAtEventService();
        $age     = $service->calculatedAges($death, $person)['AGE'];
        $elapsed = $service->calculatedAges($burial, $person)['AGE'];

        self::assertFalse($age['since_death']);
        self::assertSame(50, $age['age']->ageYears());
        self::assertTrue($elapsed['since_death']);
        self::assertSame(2, $elapsed['age']->ageDays());
        self::assertFalse($elapsed['warning']);
    }

    public function testParentDeathMarkersUseTheChildsBirthDate(): void
    {
        $father = self::createStub(Individual::class);
        $father->method('sex')->willReturn(Sex::Male);
        $father->method('getBirthDate')->willReturn(new Date('1 JAN 1870'));
        $father->method('getDeathDate')->willReturn(new Date('1 JAN 1900'));
        $mother = self::createStub(Individual::class);
        $mother->method('sex')->willReturn(Sex::Female);
        $mother->method('getBirthDate')->willReturn(new Date(''));
        $mother->method('getDeathDate')->willReturn(new Date('31 MAR 1900'));
        $family = self::createStub(Family::class);
        $family->method('spouses')->willReturn(new Collection([$father, $mother]));
        $child = self::createStub(Individual::class);
        $child->method('childFamilies')->willReturn(new Collection([$family]));

        $service = new AgeAtEventService();
        $parents = $service->parentAges($child, new Date('1 JAN 1900'));

        self::assertFalse($parents[0]['died']);
        self::assertSame(30, $parents[0]['age']->ageYears());
        self::assertTrue($parents[1]['died']);
        self::assertFalse($parents[1]['age']->isValid());
        self::assertCount(1, $service->parentAges($child, new Date('31 DEC 1899')));
    }

    public function testRecordedAgeSurvivesWhenCremationRulesOutCalculatedAge(): void
    {
        $person = self::createStub(Individual::class);
        $person->method('tag')->willReturn('INDI');
        $person->method('getBirthDate')->willReturn(new Date('1 JAN 1900'));
        $person->method('facts')->willReturn(new Collection([new Fact("1 CREM\n2 DATE 1 JAN 1950", $person, '')]));
        $probate = new Fact("1 PROB\n2 DATE 1 JAN 1951\n2 AGE 50y", $person, '');
        $service = new AgeAtEventService();

        self::assertSame([], $service->calculatedAges($probate, $person));
        self::assertSame('50y', $service->recordedAges($probate)['AGE']);
    }
}
