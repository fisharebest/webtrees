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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Encoding\UTF8;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\ClippingsCartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(ClippingsCartModule::class)]
class ClippingsCartModuleTest extends TestCase
{
    #[TestWith(['I1', 'children'])]
    #[TestWith(['@I1@', 'record'])]
    public function testAddIndividualRejectsInvalidFormValues(string $xref, string $option): void
    {
        self::createDatabase();
        $tree    = (new TreeService(new GedcomImportService()))->create('first', 'First');
        $module  = Registry::container()->get(ClippingsCartModule::class);
        $request = self::createRequest('POST', ['xref' => 'I1'], ['xref' => $xref, 'option' => $option], attributes: ['tree' => $tree]);

        $this->expectException(HttpBadRequestException::class);
        $module->postAddIndividualAction($request);
    }

    public function testClassExists(): void
    {
        self::assertTrue(class_exists(ClippingsCartModule::class));
    }

    #[TestWith(['privacy', 'none'])]
    #[TestWith(['privacy', 'user'])]
    #[TestWith(['format', 'pdf'])]
    #[TestWith(['encoding', 'unknown'])]
    #[TestWith(['line_endings', 'CR'])]
    public function testGuestDownloadRejectsUnavailableOptions(string $field, string $value): void
    {
        self::createDatabase();
        $tree   = (new TreeService(new GedcomImportService()))->create('first', 'First');
        $module = Registry::container()->get(ClippingsCartModule::class);
        $fields = [
            'filename'     => 'clippings',
            'format'       => 'gedcom',
            'privacy'      => 'visitor',
            'encoding'     => UTF8::NAME,
            'line_endings' => 'LF',
        ];
        $fields[$field] = $value;
        $request = self::createRequest('POST', params: $fields, attributes: ['tree' => $tree]);

        $this->expectException(HttpBadRequestException::class);
        $this->expectExceptionMessage($field);
        $module->postDownloadAction($request);
    }

    public function testRemoveUsesQueryXrefOnlyInCurrentTree(): void
    {
        self::createDatabase();
        $tree   = (new TreeService(new GedcomImportService()))->create('first', 'First');
        $module = Registry::container()->get(ClippingsCartModule::class);
        $module->setName('clippings');
        Session::put('cart', ['first' => ['I1' => true, 'I2' => true], 'second' => ['I1' => true]]);
        $request = self::createRequest('POST', ['xref' => 'I1'], ['xref' => 'I2'], attributes: ['tree' => $tree]);

        $module->postRemoveAction($request);

        self::assertSame(['first' => ['I2' => true], 'second' => ['I1' => true]], Session::get('cart'));
    }
}
