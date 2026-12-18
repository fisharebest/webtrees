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
use PHPUnit\Framework\Attributes\CoversClass;
use UnexpectedValueException;

#[CoversClass(Relation::class)]
#[CoversClass(RelationshipService::class)]
class RelationshipServiceTest extends TestCase
{
    public function testRelationshipsUseIndividualLinksWithoutFamilyBacklinks(): void
    {
        self::createDatabase();

        $user = (new UserService(new SystemClock()))->create('admin', 'Admin', 'admin@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $import_service = new GedcomImportService();
        $tree = (new TreeService($import_service))->create('relationships', 'Relationships');

        $records = [
            "0 @I1@ INDI\n1 SEX M\n1 FAMC @F1@",
            "0 @I2@ INDI\n1 SEX M\n1 FAMS @F1@",
            "0 @I3@ INDI\n1 SEX F\n1 FAMC @F1@",
            "0 @I4@ INDI\n1 SEX F",
            "0 @I5@ INDI\n1 SEX F\n1 FAMS @F1@",
            "0 @I6@ INDI\n1 SEX M",
            "0 @F1@ FAM\n1 HUSB @I1@\n1 CHIL @I2@\n1 CHIL @I4@",
        ];
        foreach ($records as $record) {
            $import_service->importRecord($record, $tree, true);
        }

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
}
