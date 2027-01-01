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

use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Controllers\DataFixUpdate;
use Fisharebest\Webtrees\Module\ModuleDataFixInterface;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DataFixUpdate::class)]
class DataFixUpdateTest extends TestCase
{
    public function testUpdatePassesResolvedIdentifierToModule(): void
    {
        $record = $this->createMock(GedcomRecord::class);
        $record->method('xref')->willReturn('I2');
        $record->method('canShow')->willReturn(true);
        $record->method('canEdit')->willReturn(true);
        $record->expects(self::once())->method('lock');

        $module = $this->createMock(ModuleDataFixInterface::class);
        $module->method('doesRecordNeedUpdate')->willReturn(true);
        $module->expects(self::once())->method('updateRecord')->with($record, ['xref' => 'I2', 'type' => 'INDI']);
        $modules = self::createStub(ModuleService::class);
        $modules->method('findByName')->willReturn($module);

        $request = self::createRequest('POST', query: ['xref' => 'I1', 'type' => 'INDI']);
        (new DataFixUpdate($modules))->post($request, self::createStub(Tree::class), 'example', $record);
    }
}
