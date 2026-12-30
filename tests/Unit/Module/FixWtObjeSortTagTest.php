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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\FixWtObjeSortTag;
use Fisharebest\Webtrees\Services\DataFixService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(FixWtObjeSortTag::class)]
class FixWtObjeSortTagTest extends TestCase
{
    public function testBothSortTagsAreFoundWithinTheSelectedTreeAndRange(): void
    {
        self::createDatabase();

        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('first', 'First');
        $other  = $trees->create('second', 'Second');
        $fix    = new FixWtObjeSortTag(new DataFixService());

        $import->importRecord("0 @I1@ INDI\n1 _PGV_OBJE_SORT @M1@", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 _WT_OBJE_SORT @M2@", $tree, true);
        $import->importRecord("0 @I3@ INDI\n1 OBJE @M3@", $tree, true);
        $import->importRecord("0 @I4@ INDI\n1 _PGV_OBJE_SORT @M4@", $other, true);
        $import->importRecord("0 @I5@ INDI\n1 _PGVXOBJE_SORT @M5@", $tree, true);

        self::assertEqualsCanonicalizing(['I1', 'I2'], $fix->individualsToFix($tree, [])->array());
        self::assertSame(['I2'], $fix->individualsToFix($tree, ['start' => 'I2', 'end' => 'I3'])->array());
    }

    public function testClass(): void
    {
        self::assertTrue(class_exists(FixWtObjeSortTag::class));
    }

    public function testPhpGedViewSortTagIsRemovedAfterReorderingMedia(): void
    {
        self::createDatabase();

        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('test', 'Test');
        $import->importRecord("0 @M1@ OBJE\n1 FILE first.jpg", $tree, true);
        $import->importRecord("0 @M2@ OBJE\n1 FILE second.jpg", $tree, true);

        $old     = "0 @I1@ INDI\n1 DEAT Y\n1 OBJE @M1@\n1 OBJE @M2@\n1 _PGV_OBJE_SORT @M2@";
        $new     = "0 @I1@ INDI\n1 DEAT Y\n1 OBJE @M2@\n1 OBJE @M1@";
        $service = new DataFixService();
        $fix     = new FixWtObjeSortTag($service);

        self::assertSame(
            $service->gedcomDiff($tree, $old, $new),
            $fix->previewUpdate(new Individual('I1', $old, null, $tree), [])
        );
    }
}
