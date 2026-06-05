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

namespace Fisharebest\Webtrees\Tests\Unit\Http\RequestHandlers;

use Fig\Http\Message\RequestMethodInterface;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Http\RequestHandlers\ChangeFamilyMembersAction;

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
