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

use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\User;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;

use function rawurldecode;
use function view;

#[CoversClass(GedcomRecord::class)]
class GedcomRecordTest extends TestCase
{
    private User $user;
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $user_service = new UserService(new SystemClock());
        $this->user   = $user_service->create('test', 'test', 'test', '*');
        Auth::login($this->user);

        $tree_service = new TreeService(new GedcomImportService());
        $this->tree   = $tree_service->create('test', 'test');
        $this->tree->setUserPreference($this->user, UserInterface::PREF_TREE_ROLE, Role::Manager->value);
    }

    public function tearDown(): void
    {
        $tree_service = new TreeService(new GedcomImportService());
        $tree_service->delete($this->tree);

        $user_service = new UserService(new SystemClock());
        $user_service->delete($this->user);

        parent::tearDown();
    }

    public function testAddFactChoicesRespectHiddenTags(): void
    {
        $individual = $this->tree->createIndividual('0 @@ INDI');
        $this->tree->setPreference('INDI_FACTS_QUICK', 'CHR');
        Site::setPreference('HIDE_CHR', '1');

        $html = view('fact-add-new', ['record' => $individual]);
        self::assertStringNotContainsString('value="CHR"', $html);
        self::assertStringNotContainsString('/CHR', rawurldecode($html));
        self::assertContains('CHR', (new GedcomEditService())->factsToAdd($individual, true));

        Site::setPreference('HIDE_CHR', '0');
        $html = view('fact-add-new', ['record' => $individual]);
        self::assertStringContainsString('value="CHR"', $html);
        self::assertStringContainsString('/CHR', rawurldecode($html));
    }

    public function testAddFactChoicesRespectPrivacy(): void
    {
        $individual = $this->tree->createIndividual('0 @@ INDI');
        $this->tree->setPreference('INDI_FACTS_QUICK', 'SSN,OCCU');
        $this->tree->setUserPreference($this->user, UserInterface::PREF_TREE_ROLE, Role::Editor->value);

        $html = view('fact-add-new', ['record' => $individual]);

        self::assertStringNotContainsString('SSN', $html);
        self::assertNotContains('SSN', (new GedcomEditService())->factsToAdd($individual, true));
        self::assertStringContainsString('value="OCCU"', $html);
        self::assertStringContainsString('/OCCU', rawurldecode($html));
        self::assertArrayNotHasKey('SSN', $individual->missingFacts());
        self::assertArrayHasKey('OCCU', $individual->missingFacts());
    }

    #[TestWith(['0'])]
    #[TestWith(['1'])]
    public function testCreatedSourceShowsItsTitleImmediately(string $auto_accept): void
    {
        $this->user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, $auto_accept);
        $source = $this->tree->createRecord("0 @@ SOUR\n1 TITL Census of 1911");

        self::assertStringContainsString('Census of 1911', view('selects/source', ['source' => $source]));
    }

    public function testCreateFact(): void
    {
        $individual = $this->tree->createIndividual('0 @@ INDI');

        $individual->createFact('1 FACT foo', false);
        $individual->createFact('1 FACT foo', false);
        $individual->createFact('1 FACT bar', false);
        $individual->createFact('1 FACT bar', false);

        $facts = $individual->facts(['FACT']);

        self::assertCount(4, $facts);

        $individual->createFact('1 FACT baz', false, $facts->get(2));

        $facts = $individual->facts(['FACT']);

        self::assertCount(5, $facts);
        self::assertSame('1 FACT foo', $facts->get(0)->gedcom());
        self::assertSame('1 FACT foo', $facts->get(1)->gedcom());
        self::assertSame('1 FACT baz', $facts->get(2)->gedcom());
        self::assertSame('1 FACT bar', $facts->get(3)->gedcom());
        self::assertSame('1 FACT bar', $facts->get(4)->gedcom());
    }

    public function createFactWithInvalidData(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $individual = $this->tree->createIndividual('0 @@ INDI');
        $individual->createFact('2 FOO bar', false);
    }

    public function testDeleteFact(): void
    {
        $individual = $this->tree->createIndividual('0 @@ INDI');

        $individual->createFact('1 FACT foo', false);
        $individual->createFact('1 FACT foo', false);
        $individual->createFact('1 FACT bar', false);
        $individual->createFact('1 FACT bar', false);

        $facts = $individual->facts(['FACT']);

        $individual->deleteFact($facts->get(2)->id(), false);

        $facts = $individual->facts(['FACT']);

        self::assertCount(3, $facts);
        self::assertSame('1 FACT foo', $facts->get(0)->gedcom());
        self::assertSame('1 FACT foo', $facts->get(1)->gedcom());
        self::assertSame('1 FACT bar', $facts->get(2)->gedcom());
    }

    public function testDeleteRecordCreatesPendingChange(): void
    {
        $this->user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '0');

        $import_service = new GedcomImportService();
        $import_service->importRecord('0 @I1@ INDI', $this->tree, true);

        $individual = Registry::individualFactory()->make('I1', $this->tree);
        self::assertNotNull($individual);

        $individual->deleteRecord();

        $changes = DB::query()
            ->select('new_gedcom', 'status', 'user_id')
            ->from('change')
            ->whereEqual('gedcom_id', $this->tree->id())
            ->whereEqual('xref', 'I1')
            ->get();

        self::assertCount(1, $changes);
        self::assertSame('', $changes[0]->new_gedcom);
        self::assertSame(ChangeStatus::Pending->value, $changes[0]->status);
        self::assertSame($this->user->id(), $changes[0]->user_id);
    }

    public function testUpdateFact(): void
    {
        $individual = $this->tree->createIndividual('0 @@ INDI');

        $individual->createFact('1 FACT foo', false);
        $individual->createFact('1 FACT foo', false);
        $individual->createFact('1 FACT bar', false);
        $individual->createFact('1 FACT bar', false);

        $facts = $individual->facts(['FACT']);

        $individual->updateFact($facts->get(2)->id(), '1 FACT baz', false);

        $facts = $individual->facts(['FACT']);

        self::assertCount(4, $facts);
        self::assertSame('1 FACT foo', $facts->get(0)->gedcom());
        self::assertSame('1 FACT foo', $facts->get(1)->gedcom());
        self::assertSame('1 FACT baz', $facts->get(2)->gedcom());
        self::assertSame('1 FACT bar', $facts->get(3)->gedcom());
    }

    public function testEditingKeepsFactsWithRestrictionNotice(): void
    {
        $individual = $this->tree->createIndividual("0 @@ INDI\n1 FACT foo\n2 RESN confidential\n1 FACT bar\n2 RESN privacy\n1 FACT baz\n2 RESN none\n1 FACT qux");

        // The manager can see all of them...
        $facts = $individual->facts(['FACT']);

        self::assertCount(4, $facts);

        // ...and editing the record must not delete them.
        $individual->updateFact($facts->get(3)->id(), '1 FACT quux', false);
        $individual->createFact('1 FACT corge', false);

        $facts = $individual->facts(['FACT']);

        self::assertCount(5, $facts);
        self::assertSame("1 FACT foo\n2 RESN confidential", $facts->get(0)->gedcom());
        self::assertSame("1 FACT bar\n2 RESN privacy", $facts->get(1)->gedcom());
        self::assertSame("1 FACT baz\n2 RESN none", $facts->get(2)->gedcom());
        self::assertSame('1 FACT quux', $facts->get(3)->gedcom());
        self::assertSame('1 FACT corge', $facts->get(4)->gedcom());
    }

    public function updateFactWithInvalidData(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $individual = $this->tree->createIndividual('0 @@ INDI');
        $individual->createFact('1 FACT foo', false);
        $facts = $individual->facts(['FACT']);
        $individual->updateFact($facts->get(0)->id(), '2 FOO bar', false);
    }

    public function testSortFactsForIndividualUsesDateAndTypeRules(): void
    {
        $individual = $this->tree->createIndividual('0 @@ INDI');

        $individual->createFact('1 OCCU Farmer', false);
        $individual->createFact("1 DEAT\n2 DATE 1 JAN 2000", false);
        $individual->createFact("1 BIRT\n2 DATE 1 JAN 1950", false);

        $facts = $individual->facts(['BIRT', 'OCCU', 'DEAT'], true);

        self::assertSame(['INDI:BIRT', 'INDI:OCCU', 'INDI:DEAT'], $facts->map(static fn (Fact $fact): string => $fact->tag())->array());
    }

    public function testSortFactsForFamilyOrdersUndatedFactsByType(): void
    {
        $family = $this->tree->createFamily('0 @@ FAM');

        $family->createFact('1 DIV', false);
        $family->createFact('1 MARR', false);

        $facts = $family->facts(['MARR', 'DIV'], true);

        self::assertSame(['FAM:MARR', 'FAM:DIV'], $facts->map(static fn (Fact $fact): string => $fact->tag())->array());
    }
}
