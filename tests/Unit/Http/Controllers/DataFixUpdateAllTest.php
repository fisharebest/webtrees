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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Http\Controllers\DataFixUpdateAll;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleDataFixInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(DataFixUpdateAll::class)]
class DataFixUpdateAllTest extends TestCase
{
    public function testBatchUsesResolvedRangeAndPreservesModuleOptions(): void
    {
        self::createDatabase();
        $tree   = Registry::container()->get(TreeService::class)->create('test', 'Test');
        $module = $this->createMock(ModuleDataFixInterface::class);
        $module->expects(self::once())->method('recordsToFix')
            ->with($tree, ['start' => 'I2', 'end' => 'I3', 'type' => 'INDI'])
            ->willReturn(new Collection());
        $modules = self::createStub(ModuleService::class);
        $modules->method('findByName')->willReturn($module);
        Registry::container()->set(ModuleService::class, $modules);

        $request = self::createRequest('POST', query: ['start' => 'I1', 'type' => 'INDI'], params: ['start' => 'I2', 'end' => 'I3'], attributes: [
            'tree'     => $tree,
            'data_fix' => 'example',
        ])->withAttribute('route', new Route('/', DataFixUpdateAll::class));

        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    #[TestWith(["\xff"])]
    #[TestWith([['nested' => null]])]
    public function testInvalidModuleOptionsAreRejectedBeforeSelectingRecords(mixed $option): void
    {
        $module = $this->createMock(ModuleDataFixInterface::class);
        $module->expects(self::never())->method('recordsToFix');
        $modules = self::createStub(ModuleService::class);
        $modules->method('findByName')->willReturn($module);
        Registry::container()->set(ModuleService::class, $modules);

        $request = self::createRequest('POST')->withQueryParams(['option' => $option]);
        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(DataFixUpdateAll::class)->post($request, self::createStub(Tree::class), 'example');
    }

    #[TestWith(['I1', ''])]
    #[TestWith(['', 'I2'])]
    #[TestWith(['@I1@', 'I2'])]
    #[TestWith(['I1', 'I 2'])]
    public function testInvalidRangeRejectedBeforeSelectingRecords(string $start, string $end): void
    {
        self::createDatabase();
        $tree = Registry::container()->get(TreeService::class)->create('test', 'Test');

        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(DataFixUpdateAll::class)->post(self::createRequest('POST'), $tree, 'fix-duplicate-links', $start, $end);
    }
}
