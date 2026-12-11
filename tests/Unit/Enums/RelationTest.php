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

namespace Fisharebest\Webtrees\Tests\Unit\Enums;

use Fisharebest\Webtrees\Enums\Relation;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Relation::class)]
class RelationTest extends TestCase
{
    private function individual(string $xref, Sex $sex): Individual
    {
        $individual = self::createStub(Individual::class);
        $individual->method('xref')->willReturn($xref);
        $individual->method('sex')->willReturn($sex);

        return $individual;
    }

    private function family(string $gedcom): Family
    {
        $family = self::createStub(Family::class);
        $family->method('gedcom')->willReturn($gedcom);

        return $family;
    }

    public function testConsistentLinks(): void
    {
        $family = $this->family("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 CHIL @I3@\n1 CHIL @I4@");

        $father = $this->individual('I1', Sex::Male);
        $mother = $this->individual('I2', Sex::Female);
        $son    = $this->individual('I3', Sex::Male);
        $sister = $this->individual('I4', Sex::Female);

        self::assertSame(Relation::Wife, Relation::fromFamilyLinks($father, $family, $mother));
        self::assertSame(Relation::Father, Relation::fromFamilyLinks($son, $family, $father));
        self::assertSame(Relation::Son, Relation::fromFamilyLinks($father, $family, $son));
        self::assertSame(Relation::Sister, Relation::fromFamilyLinks($son, $family, $sister));
    }

    /**
     * GEDCOM imported from other software can contain an INDI with FAMC/FAMS pointing to a FAM
     * that has no matching HUSB/WIFE/CHIL line.  This must not crash the individual page.
     */
    public function testMissingBacklinkDoesNotCrash(): void
    {
        $family = $this->family("0 @F1@ FAM\n1 HUSB @I1@\n1 CHIL @I3@");

        $husband  = $this->individual('I1', Sex::Male);
        $child    = $this->individual('I3', Sex::Male);
        $stranger = $this->individual('I9', Sex::Female);

        // webtrees converts PHP warnings into exceptions, so do the same here.
        set_error_handler(static function (int $errno, string $errstr): never {
            throw new \ErrorException($errstr, 0, $errno);
        });

        try {
            self::assertSame(Relation::Wife, Relation::fromFamilyLinks($husband, $family, $stranger));
            self::assertSame(Relation::Son, Relation::fromFamilyLinks($stranger, $family, $child));
            self::assertSame(Relation::Wife, Relation::fromFamilyLinks($stranger, $family, $stranger));
        } finally {
            restore_error_handler();
        }
    }
}
