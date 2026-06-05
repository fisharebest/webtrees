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

namespace Fisharebest\Webtrees;

use Fig\Http\Message\RequestMethodInterface;
use Fisharebest\Webtrees\Contracts\GedcomRecordFactoryInterface;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException;
use Fisharebest\Webtrees\Http\Middleware\UseTransaction;
use Fisharebest\Webtrees\Http\RequestHandlers\DeleteRecord;
use Fisharebest\Webtrees\Http\RequestHandlers\PendingChangesAcceptChange;
use Fisharebest\Webtrees\Http\RequestHandlers\PendingChangesRejectChange;
use Fisharebest\Webtrees\Http\RequestHandlers\SearchReplaceAction;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DeleteRecord::class)]
#[CoversClass(PendingChangesAcceptChange::class)]
#[CoversClass(PendingChangesRejectChange::class)]
#[CoversClass(SearchReplaceAction::class)]
#[CoversClass(UseTransaction::class)]
class RecordChangesTest extends TestCase
{
    protected static bool $uses_database = true;

    private GedcomImportService $import_service;
    private TreeService $tree_service;
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->import_service = new GedcomImportService();
        $this->tree_service   = new TreeService($this->import_service);
        $this->tree           = $this->tree_service->create('family', 'Family');
        $user                 = (new UserService())->create('editor', 'Editor', 'editor@example.com', 'secret');
        $this->tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, UserInterface::ROLE_EDITOR);
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '0');
        Auth::login($user);
    }

    /** @return array<string, array{string, string}> */
    public static function replacementContexts(): array
    {
        return [
            'all'   => ['all', '1 NOTE Original'],
            'name'  => ['name', '1 NAME Original /Name/'],
            'place' => ['place', "1 BIRT\n2 PLAC Original, England"],
        ];
    }

    public function testDeleteRollsBackFamilyDeletionWhenRemainingMemberIsLocked(): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n1 FAMS @F1@", $this->tree, true);
        $this->import_service->importRecord("0 @I2@ INDI\n1 FAMS @F1@\n1 RESN LOCKED", $this->tree, true);
        $this->import_service->importRecord("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@", $this->tree, true);

        $request = self::createRequest(RequestMethodInterface::METHOD_POST, attributes: [
            'tree' => $this->tree,
            'xref' => 'I1',
        ]);

        try {
            (new UseTransaction())->process($request, new DeleteRecord(new LinkedRecordService()));
            self::fail('Deleting the family would unlink a locked individual.');
        } catch (HttpAccessDeniedException) {
            self::assertSame(0, DB::table('change')->where('gedcom_id', '=', $this->tree->id())->count());
        }
    }

    public function testReviewChangesWithoutAnAcceptedRecord(): void
    {
        $service = new PendingChangesService($this->import_service);
        $record  = $this->tree->createIndividual("0 @@ INDI\n1 NAME First /Name/");
        $xref    = $record->xref();
        $record->updateRecord("0 @$xref@ INDI\n1 NAME Second /Name/", false);

        $changes = DB::table('change')
            ->where('gedcom_id', '=', $this->tree->id())
            ->where('xref', '=', $xref)
            ->orderBy('change_id');
        [$first, $second] = $changes->pluck('change_id')->all();
        $individual = DB::table('individuals')->where('i_file', '=', $this->tree->id())->where('i_id', '=', $xref);

        // A pending addition may not be available from the record factory.
        $factory = self::createStub(GedcomRecordFactoryInterface::class);
        $factory->method('make')->willReturn(null);
        Registry::gedcomRecordFactory($factory);

        $request = self::createRequest(RequestMethodInterface::METHOD_POST, attributes: [
            'tree' => $this->tree,
            'xref' => $xref,
        ]);
        (new PendingChangesRejectChange($service))->handle($request->withAttribute('change', (string) $second));
        self::assertSame(['pending', 'rejected'], $changes->pluck('status')->all());
        self::assertFalse($individual->exists());

        (new PendingChangesAcceptChange($service))->handle($request->withAttribute('change', (string) $first));
        self::assertSame(['accepted', 'rejected'], $changes->pluck('status')->all());
        self::assertStringContainsString('1 NAME First /Name/', $individual->value('i_gedcom'));
    }

    #[DataProvider('replacementContexts')]
    public function testSearchReplaceSkipsLockedRecords(string $context, string $fact): void
    {
        $this->import_service->importRecord("0 @I1@ INDI\n" . $fact, $this->tree, true);
        $this->import_service->importRecord("0 @I2@ INDI\n" . $fact . "\n1 RESN LOCKED", $this->tree, true);

        $request = self::createRequest(RequestMethodInterface::METHOD_POST, params: [
            'context' => $context,
            'search'  => 'Original',
            'replace' => 'Updated',
        ], attributes: ['tree' => $this->tree]);
        (new SearchReplaceAction(new SearchService($this->tree_service)))->handle($request);

        $changes = DB::table('change')->where('gedcom_id', '=', $this->tree->id())->get();
        self::assertCount(1, $changes);
        self::assertSame('I1', $changes[0]->xref);
        self::assertStringContainsString('Updated', $changes[0]->new_gedcom);
    }
}
