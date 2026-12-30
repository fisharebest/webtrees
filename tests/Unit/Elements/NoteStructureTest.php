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

namespace Fisharebest\Webtrees\Tests\Unit\Elements;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Elements\NoteStructure;
use Fisharebest\Webtrees\Report\Element;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Element::class)]
#[CoversClass(NoteStructure::class)]
class NoteStructureTest extends AbstractElementTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        self::$element = new NoteStructure('label');
    }

    public function testCanonical(): void
    {
        self::assertSame('Foo  bAr  baZ', self::$element->canonical('Foo  bAr  baZ'));
        self::assertSame('  Foo  bAr  baZ  ', self::$element->canonical("\t Foo\t bAr \tbaZ\t "));
        self::assertSame("Foo \n\n bAr \n baZ", self::$element->canonical("\nFoo \n\r bAr \r\n baZ\r"));
    }

    public function testMarkdownTableRemainsExpandable(): void
    {
        $tree = self::createStub(Tree::class);
        $tree->method('getPreference')->willReturn('markdown');

        $html = self::$element->labelValue("Name | Age\n--- | ---\nJo | 42", $tree);

        self::assertStringContainsString('data-bs-toggle="collapse"', $html);
        self::assertStringContainsString('<div class="wt-markdown">', $html);
        self::assertStringContainsString('<table>', $html);
    }

    public function testSingleLineNotesKeepInlineFormatting(): void
    {
        $tree = self::createStub(Tree::class);
        $tree->method('getPreference')->willReturn('markdown');

        $html = self::$element->labelValue('A **short** note', $tree);

        self::assertStringContainsString('A <strong>short</strong> note', $html);
        self::assertStringNotContainsString('data-bs-toggle', $html);
    }

    public function testSingleLineSharedNoteIsJustALink(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('test', 'Test tree');
        $tree->setPreference('FORMAT_TEXT', 'none');
        DB::query('other')->insert([
            'o_file'   => $tree->id(),
            'o_id'     => 'N1',
            'o_type'   => 'NOTE',
            'o_gedcom' => '0 @N1@ NOTE A short note',
        ]);

        $html = self::$element->labelValue('@N1@', $tree);

        self::assertStringContainsString('>A short note</a>', $html);
        self::assertStringNotContainsString('data-bs-toggle', $html);
    }
}
