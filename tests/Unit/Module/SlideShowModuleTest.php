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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\ModuleBlockInterface;
use Fisharebest\Webtrees\Module\SlideShowModule;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(SlideShowModule::class)]
class SlideShowModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(SlideShowModule::class));
    }

    #[TestWith(["1 FILE test.jpg\n2 FORM jpg\n3 TYPE photo"])]
    #[TestWith(['1 FILE test.jpg'])]
    public function testFindsImagesWithOrWithoutFormat(string $file): void
    {
        self::createDatabase();

        $user_service = new UserService(new SystemClock());
        $user         = $user_service->create('test', 'test', 'test', '*');
        Auth::login($user);

        $import_service = new GedcomImportService();
        $tree_service   = new TreeService($import_service);
        $tree           = $tree_service->create('test', 'test');
        $tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, Role::Manager->value);

        $import_service->importRecord("0 @M1@ OBJE\n" . $file, $tree, false);
        $import_service->importRecord("0 @I1@ INDI\n1 NAME Test\n1 OBJE @M1@", $tree, false);

        $module = new SlideShowModule(new LinkedRecordService());
        self::createRequest(query: ['start' => '1', 'delay' => '1000']);
        $html   = $module->getBlock($tree, 0, ModuleBlockInterface::CONTEXT_EMBED);

        self::assertStringContainsString('data-wt-random-media-start="1"', $html);
        self::assertStringContainsString('data-wt-random-media-delay-ms="6000"', $html);
        self::assertStringContainsString('slide-show-image', $html);
        self::assertStringNotContainsString('This family tree has no images to display.', $html);
    }

    public function testInvalidDelayDoesNotSaveOtherSettings(): void
    {
        self::createDatabase();
        DB::query(table: 'module')->insert(['module_name' => 'slide-show']);
        $block_id = DB::query(table: 'block')->insertGetId([
            'block_order' => 1,
            'module_name' => 'slide-show',
        ], 'block_id');
        $request = self::createRequest('POST', params: [
            'filter'   => 'indi',
            'controls' => '1',
            'start'    => '0',
            'delay'    => '1000',
        ]);

        $this->expectException(HttpBadRequestException::class);
        try {
            (new SlideShowModule(new LinkedRecordService()))->saveBlockConfiguration($request, $block_id);
        } finally {
            self::assertSame(0, DB::query(table: 'block_setting')->whereEqual('block_id', $block_id)->count());
        }
    }
}
