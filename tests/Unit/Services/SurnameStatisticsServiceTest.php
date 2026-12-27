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
use Fisharebest\Webtrees\Services\SurnameStatisticsService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SurnameStatisticsService::class)]
class SurnameStatisticsServiceTest extends TestCase
{
    public function testBranchHeadingUsesEarliestKnownBirth(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Pat /White/\n1 BIRT\n2 DATE 1840\n1 DEAT Y\n1 FAMC @F1@", $tree, true);
        $import->importRecord("0 @I7@ INDI\n1 NAME Kim /White/\n1 BIRT\n2 DATE 1810\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 WIFE @I7@\n1 CHIL @I6@", $tree, true);

        $service = new SurnameService();
        $details = $service->surname($tree, 'WHITE');
        self::assertNotNull($details);
        $branches = (new SurnameStatisticsService())->branches($details['individuals']);

        self::assertCount(1, $branches);
        self::assertSame('I7', $branches[0]['head']->xref());
        self::assertSame(3, $branches[0]['size']);
    }

    public function testEarliestPlaceIncludesVisibleFamilyEvents(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 FAMS @F1@\n1 DEAT\n2 DATE 1860\n2 PLAC York", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 MARR\n2 DATE 1830\n2 PLAC London\n1 RESI\n2 DATE 1820\n2 PLAC Bath\n2 RESN privacy", $tree, true);

        $service = new SurnameService();
        $details = $service->surname($tree, 'WHITE');
        self::assertNotNull($details);
        $individuals = $details['individuals'];
        $summary = (new SurnameStatisticsService())->summary($individuals, $service->families($individuals));
        self::assertSame('London', $summary['earliest_place']?->place()->gedcomName());
    }
}
