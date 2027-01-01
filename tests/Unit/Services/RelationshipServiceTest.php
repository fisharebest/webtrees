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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\Relation;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\RelationshipService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use UnexpectedValueException;

use function end;

#[CoversClass(Relation::class)]
#[CoversClass(RelationshipService::class)]
class RelationshipServiceTest extends TestCase
{
    /**
     * @param list<string> $records
     */
    private function importFamilies(array $records): Tree
    {
        self::createDatabase();

        $user = (new UserService(new SystemClock()))->create('admin', 'Admin', 'admin@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $import_service = new GedcomImportService();
        $tree           = (new TreeService($import_service))->create('relationships', 'Relationships');

        foreach ($records as $record) {
            $import_service->importRecord($record, $tree, true);
        }

        return $tree;
    }

    public function testCloseRelativesUseTheShortestPathWithinTwoFamilies(): void
    {
        $tree = $this->importFamilies([
            "0 @I1@ INDI\n1 FAMC @F1@\n1 FAMS @F2@",
            "0 @I2@ INDI\n1 SEX F\n1 FAMS @F1@\n1 FAMC @F3@",
            "0 @I3@ INDI\n1 SEX M\n1 FAMC @F2@",
            "0 @I4@ INDI\n1 SEX F\n1 FAMS @F3@\n1 FAMC @F4@",
            "0 @I5@ INDI\n1 SEX M\n1 FAMS @F4@",
            "0 @F1@ FAM\n1 WIFE @I2@\n1 CHIL @I1@",
            "0 @F2@ FAM\n1 HUSB @I1@\n1 CHIL @I3@",
            "0 @F3@ FAM\n1 WIFE @I4@\n1 CHIL @I2@",
            "0 @F4@ FAM\n1 HUSB @I5@\n1 CHIL @I4@",
        ]);

        $individual = Registry::individualFactory()->make('I1', $tree);
        self::assertInstanceOf(Individual::class, $individual);

        $relatives = [];
        foreach ((new RelationshipService())->closeRelativePaths($individual) as $path) {
            $relatives[] = end($path)->xref();
        }

        self::assertSame(['I2', 'I3', 'I4'], $relatives);
    }

    public function testFamilyGroupsListDirectFamiliesBeforeDistinctStepfamilies(): void
    {
        $tree = $this->importFamilies([
            "0 @I1@ INDI\n1 FAMS @F1@\n1 FAMS @F2@\n1 FAMS @F3@",
            "0 @I2@ INDI\n1 FAMS @F1@\n1 FAMS @F3@\n1 FAMS @F4@",
            "0 @I3@ INDI\n1 FAMS @F2@\n1 FAMS @F5@",
            "0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@",
            "0 @F2@ FAM\n1 HUSB @I1@\n1 WIFE @I3@",
            "0 @F3@ FAM\n1 HUSB @I1@\n1 WIFE @I2@",
            "0 @F4@ FAM\n1 WIFE @I2@",
            "0 @F5@ FAM\n1 WIFE @I3@",
        ]);

        $individual = Registry::individualFactory()->make('I1', $tree);
        self::assertInstanceOf(Individual::class, $individual);

        $family_xrefs = [];
        foreach ((new RelationshipService())->familyGroups($individual) as $group) {
            $family_xrefs[] = end($group['path'])->xref();
        }

        self::assertSame(['F1', 'F2', 'F3', 'F4', 'F5'], $family_xrefs);
    }

    public function testFamilyGroupsWithUnknownSpouse(): void
    {
        $tree = $this->importFamilies([
            "0 @I1@ INDI\n1 FAMC @F1@",
            "0 @I2@ INDI\n1 SEX F\n1 FAMS @F1@\n1 FAMS @F2@",
            "0 @F1@ FAM\n1 WIFE @I2@\n1 CHIL @I1@",
            "0 @F2@ FAM\n1 WIFE @I2@",
        ]);

        $child  = Registry::individualFactory()->make('I1', $tree);
        $mother = Registry::individualFactory()->make('I2', $tree);
        $family = Registry::familyFactory()->make('F2', $tree);
        self::assertInstanceOf(Individual::class, $child);
        self::assertInstanceOf(Individual::class, $mother);
        self::assertInstanceOf(Family::class, $family);

        $service = new RelationshipService();
        self::assertSame('Mother’s family with an unknown individual', $service->familyGroups($child)[1]['label']);
        self::assertSame($family->fullName(), $service->familyGroups($mother)[1]['label']);
    }

    public function testRelationshipsUseIndividualLinksWithoutFamilyBacklinks(): void
    {
        $tree = $this->importFamilies([
            "0 @I1@ INDI\n1 SEX M\n1 FAMC @F1@",
            "0 @I2@ INDI\n1 SEX M\n1 FAMS @F1@",
            "0 @I3@ INDI\n1 SEX F\n1 FAMC @F1@",
            "0 @I4@ INDI\n1 SEX F",
            "0 @I5@ INDI\n1 SEX F\n1 FAMS @F1@",
            "0 @I6@ INDI\n1 SEX M",
            "0 @F1@ FAM\n1 HUSB @I1@\n1 CHIL @I2@\n1 CHIL @I4@",
        ]);

        $son = Registry::individualFactory()->make('I1', $tree);
        $father = Registry::individualFactory()->make('I2', $tree);
        $sister = Registry::individualFactory()->make('I3', $tree);
        $unlinked = Registry::individualFactory()->make('I4', $tree);
        $wife = Registry::individualFactory()->make('I5', $tree);
        $stranger = Registry::individualFactory()->make('I6', $tree);
        $family = Registry::familyFactory()->make('F1', $tree);
        self::assertInstanceOf(Individual::class, $son);
        self::assertInstanceOf(Individual::class, $father);
        self::assertInstanceOf(Individual::class, $sister);
        self::assertInstanceOf(Individual::class, $unlinked);
        self::assertInstanceOf(Individual::class, $wife);
        self::assertInstanceOf(Individual::class, $stranger);
        self::assertInstanceOf(Family::class, $family);

        self::assertSame(Relation::Father, Relation::fromFamilyLinks($son, $family, $father));
        self::assertSame(Relation::Son, Relation::fromFamilyLinks($father, $family, $son));
        self::assertSame(Relation::Sister, Relation::fromFamilyLinks($son, $family, $sister));
        self::assertSame(Relation::Wife, Relation::fromFamilyLinks($father, $family, $wife));

        $service = new RelationshipService();
        self::assertSame('father', $service->getCloseRelationshipName($son, $father));
        self::assertSame('sister', $service->getCloseRelationshipName($son, $sister));
        self::assertSame('', $service->getCloseRelationshipName($son, $unlinked));

        $unlinked->updateRecord("0 @I4@ INDI\n1 SEX F\n1 FAMC @F1@", false);
        self::assertSame('sister', $service->getCloseRelationshipName($son, $unlinked));

        $unlinked->updateRecord("0 @I4@ INDI\n1 SEX F", false);
        self::assertSame('', $service->getCloseRelationshipName($son, $unlinked));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Individual I6 has no FAMC/FAMS link to family F1.');
        Relation::fromFamilyLinks($son, $family, $stranger);
    }

    public function testRelationshipsUseFamilyLinksWithoutIndividualBacklinks(): void
    {
        $tree = $this->importFamilies([
            "0 @I1@ INDI\n1 SEX M\n1 FAMC @F1@",
            "0 @I2@ INDI\n1 SEX M",
            "0 @I3@ INDI\n1 SEX F",
            "0 @I4@ INDI\n1 SEX F",
            "0 @F1@ FAM\n1 HUSB @I2@\n1 WIFE @I3@\n1 CHIL @I1@\n1 CHIL @I4@",
        ]);

        $son = Registry::individualFactory()->make('I1', $tree);
        $father = Registry::individualFactory()->make('I2', $tree);
        $mother = Registry::individualFactory()->make('I3', $tree);
        $daughter = Registry::individualFactory()->make('I4', $tree);
        $family = Registry::familyFactory()->make('F1', $tree);
        self::assertInstanceOf(Individual::class, $son);
        self::assertInstanceOf(Individual::class, $father);
        self::assertInstanceOf(Individual::class, $mother);
        self::assertInstanceOf(Individual::class, $daughter);
        self::assertInstanceOf(Family::class, $family);

        self::assertSame(Relation::Father, Relation::fromFamilyLinks($son, $family, $father));
        self::assertSame(Relation::Mother, Relation::fromFamilyLinks($son, $family, $mother));
        self::assertSame(Relation::Sister, Relation::fromFamilyLinks($son, $family, $daughter));
        self::assertSame(Relation::Daughter, Relation::fromFamilyLinks($father, $family, $daughter));
        self::assertSame(Relation::Wife, Relation::fromFamilyLinks($father, $family, $mother));
    }
}
