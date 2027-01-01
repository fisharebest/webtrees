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

namespace Fisharebest\Webtrees\Tests\Feature;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\Http\Controllers\EditNote;
use Fisharebest\Webtrees\Http\Controllers\EditRecord;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Services\GedcomExportService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function str_repeat;

#[CoversClass(GedcomImportService::class)]
class ImportGedcomTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    /** @return array<string, array{string, string}> */
    public static function concatenatedNotes(): array
    {
        return [
            'split word'             => ["NOTE genea\n1 CONC logy", 'NOTE genealogy'],
            'explicit space'         => ["NOTE first\n1 CONC  second", 'NOTE first second'],
            'empty shared note'      => ["NOTE\n1 CONC first", 'NOTE first'],
            'empty inline note'      => ["REPO\n1 NOTE\n2 CONC first", "REPO\n1 NOTE first"],
            'empty continuation'     => ["NOTE first\n1 CONT\n1 CONC second", "NOTE first\n1 CONT second"],
            'empty concatenation'    => ["NOTE\n1 CONC\n1 CONT text", "NOTE\n1 CONT text"],
            'repeated concatenation' => ["NOTE\n1 CONT\n1 CONC\n1 CONC genea\n1 CONC logy", "NOTE\n1 CONT genealogy"],
        ];
    }

    #[DataProvider('concatenatedNotes')]
    public function testConcatenatedNotes(string $input, string $expected): void
    {
        $service = new GedcomImportService();
        $tree    = (new TreeService($service))->create('family', 'Family');
        $service->importRecord('0 @N1@ ' . $input, $tree, false);

        self::assertSame('0 @N1@ ' . $expected, $this->storedRecord($tree));
    }

    public function testEditSharedNote(): void
    {
        $service = new GedcomImportService();
        $tree    = (new TreeService($service))->create('family', 'Family');
        $user    = (new UserService(new SystemClock()))->create('editor', 'Editor', 'editor@example.com', 'secret');
        $tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, Role::Editor->value);
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);

        $service->importRecord('0 @N1@ NOTE original', $tree, false);
        $note = Registry::noteFactory()->make('N1', $tree);
        self::assertNotNull($note);
        $request = self::createRequest('POST', params: [
            'levels' => ['1'],
            'tags'   => ['CONC'],
            'values' => ["first\r\nsecond"],
        ], attributes: ['tree' => $tree]);
        (new EditRecord(new GedcomEditService()))->post($request, $tree, $note);
        self::assertStringStartsWith("0 @N1@ NOTE first\n1 CONT second", $this->storedRecord($tree));

        $request = self::createRequest('POST', params: ['NOTE' => "\r\nthird"], attributes: ['tree' => $tree]);
        (new EditNote())->post($request, $tree, $note);
        self::assertStringStartsWith("0 @N1@ NOTE\n1 CONT third", $this->storedRecord($tree));
    }

    public function testImportTrees(): void
    {
        $tree = $this->importTree('demo.ged');

        self::assertTrue($tree->imported());
    }

    public function testWrappedSharedNoteRoundTrip(): void
    {
        $service = new GedcomImportService();
        $tree    = (new TreeService($service))->create('family', 'Family');
        $tree->setPreference('WORD_WRAPPED_NOTES', '1');

        $export   = new GedcomExportService(new Psr17Factory(), new Psr17Factory());
        $original = '0 @N1@ NOTE ' . str_repeat('genealogy', 70);
        $wrapped  = $export->wrapLongLines($original, Gedcom::LINE_LENGTH);

        self::assertStringContainsString("\n1 CONC ", $wrapped);
        $service->importRecord($wrapped, $tree, false);
        self::assertSame($original, $this->storedRecord($tree));
    }

    private function storedRecord(Tree $tree): string
    {
        return DB::query()
            ->from('other')
            ->whereEqual('o_file', $tree->id())
            ->whereEqual('o_id', 'N1')
            ->value('o_gedcom');
    }
}
