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
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\RequestHandlers\EditNoteAction;
use Fisharebest\Webtrees\Http\RequestHandlers\EditRecordAction;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Services\GedcomExportService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;

use function str_repeat;

#[CoversClass(GedcomImportService::class)]
class SharedNoteRoundTripTest extends TestCase
{
    protected static bool $uses_database = true;

    private GedcomImportService $import_service;
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->import_service = new GedcomImportService();
        $this->tree           = (new TreeService($this->import_service))->create('family', 'Family');
    }

    public function testEditSharedNote(): void
    {
        $user = (new UserService())->create('editor', 'Editor', 'editor@example.com', 'secret');
        $this->tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, UserInterface::ROLE_EDITOR);
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);

        $this->import_service->importRecord('0 @N1@ NOTE original', $this->tree, false);
        $attributes = ['tree' => $this->tree, 'xref' => 'N1'];

        $request = self::createRequest(RequestMethodInterface::METHOD_POST, params: [
            'levels' => ['1'],
            'tags'   => ['CONC'],
            'values' => ["first\r\nsecond"],
        ], attributes: $attributes);
        (new EditRecordAction(new GedcomEditService()))->handle($request);
        self::assertStringStartsWith("0 @N1@ NOTE first\n1 CONT second", $this->storedNote());

        $request = self::createRequest(RequestMethodInterface::METHOD_POST, params: [
            'NOTE' => "\r\nthird",
        ], attributes: $attributes);
        (new EditNoteAction())->handle($request);
        self::assertStringStartsWith("0 @N1@ NOTE\n1 CONT third", $this->storedNote());
    }

    public function testWrappedSharedNoteRoundTrip(): void
    {
        $export_service = new GedcomExportService(new Psr17Factory(), new Psr17Factory());
        $original       = '0 @N1@ NOTE ' . str_repeat('genealogy', 70);
        $wrapped        = $export_service->wrapLongLines($original, Gedcom::LINE_LENGTH);

        self::assertStringContainsString("\n1 CONC ", $wrapped);
        $this->import_service->importRecord($wrapped, $this->tree, false);
        self::assertSame($original, $this->storedNote());
    }

    private function storedNote(): string
    {
        return DB::table('other')
            ->where('o_file', '=', $this->tree->id())
            ->where('o_id', '=', 'N1')
            ->value('o_gedcom');
    }
}
