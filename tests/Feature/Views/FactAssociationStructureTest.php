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

use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\RelationshipsChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversNothing;

use function view;

#[CoversNothing]
class FactAssociationStructureTest extends TestCase
{
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        Registry::container()->get(RelationshipsChartModule::class)->boot();

        $import_service = new GedcomImportService();
        $this->tree     = (new TreeService($import_service))->create('test', 'test');
        $import_service->importRecord("0 @I1@ INDI\n1 NAME Jane /Smith/\n1 DEAT Y", $this->tree, false);
    }

    public function testAssociateWithUnknownAgeHasNoAgeLabel(): void
    {
        (new GedcomImportService())->importRecord("0 @I3@ INDI\n1 NAME John /Smith/\n1 BIRT\n2 DATE AFT 1800\n1 DEAT Y", $this->tree, false);
        $individual = new Individual('I2', '0 @I2@ INDI', null, $this->tree);
        $fact       = new Fact("1 CENS\n2 DATE 1850\n2 _ASSO @I3@", $individual, '');

        $html = view('fact-association-structure', ['fact' => $fact]);

        self::assertStringContainsString('John', $html);
        self::assertStringNotContainsString('(aged ', $html);
    }

    public function testBirthAssociationHidesPrivateNotesAndCitationDetails(): void
    {
        $import_service = new GedcomImportService();
        $import_service->importRecord("0 @N1@ NOTE Private testimony\n1 RESN confidential", $this->tree, false);
        $import_service->importRecord("0 @S1@ SOUR\n1 TITL Private register\n1 RESN confidential", $this->tree, false);

        $individual = new Individual('I2', '0 @I2@ INDI', null, $this->tree);
        $fact       = new Fact("1 BIRT\n2 ASSO @I1@\n3 NOTE @N1@\n3 SOUR @S1@\n4 PAGE Private page\n3 NOTE Public testimony", $individual, '');

        $html = view('fact-association-structure', ['fact' => $fact]);

        self::assertStringContainsString('Public testimony', $html);
        self::assertStringNotContainsString('Private testimony', $html);
        self::assertStringNotContainsString('Private register', $html);
        self::assertStringNotContainsString('Private page', $html);
    }

    public function testCensusAssociationIncludesCitationDetailsButNotEventNotes(): void
    {
        (new GedcomImportService())->importRecord("0 @S1@ SOUR\n1 TITL Census register\n1 RESN none", $this->tree, false);

        $individual = new Individual('I2', '0 @I2@ INDI', null, $this->tree);
        $fact       = new Fact("1 CENS\n2 _ASSO @I1@\n3 RELA servant\n3 NOTE Housekeeper\n3 SOUR @S1@\n4 PAGE Folio 12\n2 NOTE Event note", $individual, '');

        $html = view('fact-association-structure', ['fact' => $fact]);

        self::assertStringContainsString('Housekeeper', $html);
        self::assertStringContainsString('Census register', $html);
        self::assertStringContainsString('Folio 12', $html);
        self::assertStringNotContainsString('Event note', $html);
    }

    public function testMarriageAssociationIncludesInlineAndSharedNotes(): void
    {
        (new GedcomImportService())->importRecord("0 @N1@ NOTE Shared testimony\n1 RESN none", $this->tree, false);

        $family = new Family('F1', '0 @F1@ FAM', null, $this->tree);
        $fact   = new Fact("1 MARR\n2 _ASSO @I1@\n3 RELA witness\n3 NOTE Signed by proxy\n4 CONT With permission\n3 NOTE @N1@", $family, '');

        $html = view('fact-association-structure', ['fact' => $fact]);

        self::assertStringContainsString('Signed by proxy', $html);
        self::assertStringContainsString('With permission', $html);
        self::assertStringContainsString('Shared testimony', $html);
    }
}
