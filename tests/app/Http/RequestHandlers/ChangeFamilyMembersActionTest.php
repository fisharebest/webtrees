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

namespace Fisharebest\Webtrees\Http\RequestHandlers;

use Fig\Http\Message\RequestMethodInterface;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ChangeFamilyMembersAction::class)]
class ChangeFamilyMembersActionTest extends TestCase
{
    protected static bool $uses_database = true;

    private GedcomImportService $import_service;

    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->import_service = new GedcomImportService();
        $this->tree           = (new TreeService($this->import_service))->create('family', 'Family');
        $user                 = (new UserService())->create('editor', 'Editor', 'editor@example.com', 'secret');
        $this->tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, UserInterface::ROLE_EDITOR);
        Auth::login($user);
    }

    public function testClass(): void
    {
        self::assertTrue(class_exists(ChangeFamilyMembersAction::class));
    }

    public function testCannotEditWhenTheRestrictionIsHidden(): void
    {
        $person = new Individual('I1', "0 @I1@ INDI\n1 RESN locked, none\n2 RESN confidential", null, $this->tree);
        self::assertTrue($person->canShow());
        self::assertCount(0, $person->facts(['RESN']));
        self::assertFalse($person->canEdit());

        $this->expectException(HttpAccessDeniedException::class);
        Auth::checkRecordAccess($person, true);
    }

    public function testOnlyManagersCanEditALockedRecord(): void
    {
        $person = new Individual('I1', "0 @I1@ INDI\n1 RESN NONE\n1 RESN LOCKED", null, $this->tree);
        self::assertFalse($person->canEdit());

        $this->tree->setUserPreference(Auth::user(), UserInterface::PREF_TREE_ROLE, UserInterface::ROLE_MODERATOR);
        self::assertFalse($person->canEdit());

        $this->tree->setUserPreference(Auth::user(), UserInterface::PREF_TREE_ROLE, UserInterface::ROLE_MANAGER);
        self::assertTrue($person->canEdit());
    }

    public function testLockedChildPreventsAnyChangesToTheFamily(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 NAME Parent /One/", $this->tree, true);
        $this->import_service->importRecord("0 @I2@ INDI\n1 NAME Child /Two/\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord('0 @F1@ FAM', $this->tree, true);
        $request = self::createRequest('POST', [], [
            'xref' => 'F1',
            'HUSB' => 'I1',
            'WIFE' => '',
            'CHIL' => ['I2'],
        ], [], ['tree' => $this->tree]);

        $this->expectException(HttpAccessDeniedException::class);
        try {
            (new ChangeFamilyMembersAction())->handle($request);
        } finally {
            self::assertSame(0, DB::table('change')->count());
        }
    }

    public function testUnchangedLockedParentDoesNotPreventAddingAChild(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 FAMS @F1@\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord("0 @I2@ INDI\n1 NAME Child /Two/\n2 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord("0 @F1@ FAM\n1 HUSB @I1@", $this->tree, true);
        $request = self::createRequest('POST', [], [
            'xref' => 'F1',
            'HUSB' => 'I1',
            'WIFE' => '',
            'CHIL' => ['I2'],
        ], [], ['tree' => $this->tree]);

        (new ChangeFamilyMembersAction())->handle($request);

        self::assertSame(2, DB::table('change')->count());
    }

    public function testCannotRemoveLockedChild(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 NAME Child /One/\n1 FAMC @F1@\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord("0 @F1@ FAM\n1 CHIL @I1@", $this->tree, true);

        $request = self::createRequest(RequestMethodInterface::METHOD_POST, params: [
            'xref' => 'F1',
            'HUSB' => '',
            'WIFE' => '',
            'CHIL' => [],
        ], attributes: ['tree' => $this->tree]);

        $this->expectException(HttpAccessDeniedException::class);

        (new ChangeFamilyMembersAction())->handle($request);
    }

    public function testCannotAddLockedFather(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 NAME Father /One/\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord('0 @F1@ FAM', $this->tree, true);

        $request = self::createRequest(RequestMethodInterface::METHOD_POST, params: [
            'xref' => 'F1',
            'HUSB' => 'I1',
            'WIFE' => '',
            'CHIL' => [],
        ], attributes: ['tree' => $this->tree]);

        $this->expectException(HttpAccessDeniedException::class);

        (new ChangeFamilyMembersAction())->handle($request);
    }
}
