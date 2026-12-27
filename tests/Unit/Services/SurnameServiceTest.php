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

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\SurnameService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SurnameService::class)]
class SurnameServiceTest extends TestCase
{
    public function testCompoundSurnameIsIndexedUnderBothComponents(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I1@ INDI\n1 NAME Juan /Pérez Sánchez/\n2 SURN Pérez,Sánchez\n1 DEAT Y", $tree, true);

        $surnames = (new SurnameService())->topSurnames($tree, 10);

        self::assertSame(['Pérez Sánchez' => 1], $surnames['PEREZ']);
        self::assertSame(['Pérez Sánchez' => 1], $surnames['SANCHEZ']);
    }

    public function testCountsEachPersonOncePerBaseSurname(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I1@ INDI\n1 NAME Jane /Williams/\n1 NAME Jane /Williams/\n2 TYPE married\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Jan /de Groot/\n2 SURN Groot\n1 NAME Jan /van Groot/\n2 SURN GROOT\n1 DEAT Y", $tree, true);

        $service = new SurnameService();
        $index   = $service->surnameIndex($tree, true);

        self::assertSame(1, $index['WILLIAMS']->individuals);
        self::assertSame(['Williams'], $index['WILLIAMS']->display_names);
        self::assertSame(1, $index['GROOT']->individuals);
        self::assertSame(['de Groot', 'van Groot'], $index['GROOT']->display_names);

        $details = $service->surname($tree, 'GROOT');
        self::assertNotNull($details);
        self::assertCount(1, $details['individuals']);
        self::assertEquals($index['GROOT'], $details['entry']);
        self::assertSame(['de Groot' => 1, 'van Groot' => 1], $details['forms']);
        $williams = $service->surname($tree, 'WILLIAMS');
        self::assertSame(['Williams' => 1], $williams['forms']);
        self::assertCount(0, $williams['married_only']);
    }

    public function testGivenNamesCountEachPersonOnceRegardlessOfPosition(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I1@ INDI\n1 NAME John Peter /Smith/\n1 NAME Peter John /Smith/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Jean-Paul John /Smith/\n2 GIVN Jean-Paul, John\n1 DEAT Y", $tree, true);

        $details = (new SurnameService())->surname($tree, 'SMITH');

        self::assertNotNull($details);
        self::assertEquals(['John' => 2, 'Peter' => 1, 'Jean-Paul' => 1], $details['given_names']);
    }

    public function testRankingCombinesRecordedFormsAndExcludesMarriedNames(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I1@ INDI\n1 NAME Jan /de Groot/\n2 SURN Groot\n1 NAME Jan /Smith/\n2 TYPE married\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Jo /van Groot/\n2 SURN Groot\n1 NAME Jo /Smith/\n2 TYPE married\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I3@ INDI\n1 NAME Sam /Smith/\n1 DEAT Y", $tree, true);

        $surnames = (new SurnameService())->topSurnames($tree, 1);

        self::assertCount(1, $surnames);
        self::assertSame(['de Groot, van Groot' => 2], $surnames['GROOT']);
    }

    public function testSpouseIndexCountsEachPersonOnceAcrossNamesAndFamilies(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I5@ INDI\n1 NAME Jan /de Groot/\n1 NAME Jan /van Groot/\n1 FAMS @F1@\n1 FAMS @F2@\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Sam /Groot/\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@", $tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I5@", $tree, true);

        $service = new SurnameService();
        $index   = $service->surnameIndex($tree, false, true);
        self::assertSame(1, $index['GROOT']->individuals);
        self::assertSame(['de Groot', 'van Groot'], $index['GROOT']->display_names);
        self::assertSame(2, $service->surnameIndex($tree)['GROOT']->individuals);
    }

    public function testUnknownAndAbsentSurnamesAreSeparateAndUnranked(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I1@ INDI\n1 NAME Jón Einarsson\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME John //\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I3@ INDI\n1 NAME Juan /Pérez/ //\n1 DEAT Y", $tree, true);

        $service = new SurnameService();
        $index   = $service->surnameIndex($tree);

        self::assertSame(1, $index['']->individuals);
        self::assertSame(2, $index['@N.N.']->individuals);
        $top = $service->topSurnames($tree, 10);
        self::assertArrayNotHasKey('', $top);
        self::assertArrayNotHasKey('@N.N.', $top);
        self::assertSame(['Pérez …' => 1], $top['PEREZ']);
    }
}
