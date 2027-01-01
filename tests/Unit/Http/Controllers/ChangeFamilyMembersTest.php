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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Controllers;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\Http\Controllers\ChangeFamilyMembers;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(ChangeFamilyMembers::class)]
class ChangeFamilyMembersTest extends TestCase
{
    private GedcomImportService $import_service;

    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $this->import_service = new GedcomImportService();
        $this->tree           = (new TreeService($this->import_service))->create('family', 'Family');
        $user                 = (new UserService(new SystemClock()))->create('editor', 'Editor', 'editor@example.com', 'secret');
        $this->tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, Role::Editor->value);
        Auth::login($user);
    }

    /** @param list<string> $children */
    private function post(string $husband, string $wife, array $children): void
    {
        $request = self::createRequest('POST', params: [
            'family'   => 'F1',
            'husband'  => $husband,
            'wife'     => $wife,
            'children' => $children,
        ], attributes: ['tree' => $this->tree])->withAttribute('route', new Route('/', ChangeFamilyMembers::class));

        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testCannotEditWhenTheRestrictionIsHidden(): void
    {
        $person = new Individual('I1', "0 @I1@ INDI\n1 RESN locked, none\n2 RESN confidential", null, $this->tree);
        self::assertTrue($person->canShow());
        self::assertCount(0, $person->facts(['RESN']));
        self::assertFalse($person->canEdit());

        $this->expectException(HttpForbiddenException::class);
        Auth::checkEditAccess($person);
    }

    public function testOnlyManagersCanEditALockedRecord(): void
    {
        $person = new Individual('I1', "0 @I1@ INDI\n1 RESN NONE\n1 RESN LOCKED", null, $this->tree);
        self::assertFalse($person->canEdit());

        $this->tree->setUserPreference(Auth::user(), UserInterface::PREF_TREE_ROLE, Role::Moderator->value);
        self::assertFalse($person->canEdit());

        $this->tree->setUserPreference(Auth::user(), UserInterface::PREF_TREE_ROLE, Role::Manager->value);
        self::assertTrue($person->canEdit());
    }

    public function testLockedChildPreventsAnyChangesToTheFamily(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 NAME Parent /One/", $this->tree, true);
        $this->import_service->importRecord("0 @I2@ INDI\n1 NAME Child /Two/\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord('0 @F1@ FAM', $this->tree, true);

        $this->expectException(HttpForbiddenException::class);
        try {
            $this->post('I1', '', ['I2']);
        } finally {
            self::assertSame(0, DB::query()->from('change')->count());
        }
    }

    public function testUnchangedLockedParentDoesNotPreventAddingAChild(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 FAMS @F1@\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord("0 @I2@ INDI\n1 NAME Child /Two/\n2 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord("0 @F1@ FAM\n1 HUSB @I1@", $this->tree, true);

        $this->post('I1', '', ['I2', '']);

        self::assertSame(2, DB::query()->from('change')->count());
    }

    public function testCannotRemoveLockedChild(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 NAME Child /One/\n1 FAMC @F1@\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord("0 @F1@ FAM\n1 CHIL @I1@", $this->tree, true);

        $this->expectException(HttpForbiddenException::class);

        $this->post('', '', []);
    }

    public function testCannotAddLockedFather(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 NAME Father /One/\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord('0 @F1@ FAM', $this->tree, true);

        $this->expectException(HttpForbiddenException::class);

        $this->post('I1', '', []);
    }

    /**
     * @param list<string> $children
     * @param class-string<\Throwable> $exception
     */
    #[TestWith(['I1', 'I1', [], HttpBadRequestException::class])]
    #[TestWith(['I1', '', ['I1'], HttpBadRequestException::class])]
    #[TestWith(['', '', ['I1', 'I1'], HttpBadRequestException::class])]
    #[TestWith(['', '', ['@I1@'], HttpBadRequestException::class])]
    #[TestWith(['', '', ['I9'], HttpNotFoundException::class])]
    #[TestWith(['I9', '', [], HttpNotFoundException::class])]
    public function testInvalidMembersLeaveExistingLinksIntact(string $husband, string $wife, array $children, string $exception): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 FAMS @F1@", $this->tree, true);
        $this->import_service->importRecord("0 @F1@ FAM\n1 HUSB @I1@", $this->tree, true);

        $this->expectException($exception);
        try {
            $this->post($husband, $wife, $children);
        } finally {
            self::assertSame(0, DB::query()->from('change')->count());
        }
    }

    public function testSwappingParentsPreservesBothSpouseLinks(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 FAMS @F1@", $this->tree, true);
        $this->import_service->importRecord("0 @I2@ INDI\n1 FAMS @F1@", $this->tree, true);
        $this->import_service->importRecord("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@", $this->tree, true);

        $this->post('I2', 'I1', ['']);

        self::assertSame(0, DB::query()->from('change')->whereIn('xref', ['I1', 'I2'])->count());
        $gedcom = DB::query()->from('change')->whereEqual('xref', 'F1')->orderBy(DB::descending('change_id'))->value('new_gedcom');
        self::assertStringContainsString('1 HUSB @I2@', $gedcom);
        self::assertStringContainsString('1 WIFE @I1@', $gedcom);
        self::assertStringNotContainsString('1 HUSB @I1@', $gedcom);
        self::assertStringNotContainsString('1 WIFE @I2@', $gedcom);
    }
}
