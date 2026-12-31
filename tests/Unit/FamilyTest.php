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

namespace Fisharebest\Webtrees\Tests\Unit;

use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Family::class)]
class FamilyTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(Family::class));
    }

    public function testFamilyNamesRespectTheRequestedAccessLevel(): void
    {
        self::createDatabase();
        $service = new GedcomImportService();
        $tree    = (new TreeService($service))->create('first', 'First');
        $tree->setPreference('SHOW_LIVING_NAMES', (string) AccessLevel::Manager->value);
        $service->importRecord("0 @I1@ INDI\n1 NAME Alex /Jones/\n1 RESN confidential", $tree, false);
        $service->importRecord("0 @I2@ INDI\n1 NAME Sam /Smith/\n1 RESN privacy", $tree, false);
        $family = new Family('F1', "0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@", null, $tree);

        self::assertSame('Jones,Alex + Smith,Sam', $family->getAllNames(AccessLevel::Hidden)[0]['sort']);
        self::assertSame(',Private + Smith,Sam', $family->getAllNames(AccessLevel::Member)[0]['sort']);
        self::assertSame(',Private + ,Private', $family->getAllNames()[0]['sort']);
    }
}
