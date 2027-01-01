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

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\Module\StoriesModule;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\HtmlService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

use function route;

#[CoversClass(StoriesModule::class)]
class StoriesModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(StoriesModule::class));
    }

    #[TestWith(['faq', false])]
    #[TestWith(['stories', true])]
    public function testDeleteLeavesUnrelatedBlocksAndSettingsIntact(string $name, bool $other_tree): void
    {
        self::createDatabase();
        $trees  = new TreeService(new GedcomImportService());
        $tree   = $trees->create('first', 'First');
        $owner  = $other_tree ? $trees->create('second', 'Second') : $tree;
        $module = new StoriesModule(new HtmlService(), $trees);
        $module->setName('stories');
        DB::query(table: 'module')->insert(['module_name' => $name]);
        $block_id = DB::query(table: 'block')->insertGetId([
            'module_name' => $name,
            'gedcom_id'   => $owner->id(),
            'block_order' => 1,
        ], 'block_id');
        DB::query(table: 'block_setting')->insert([
            'block_id'      => $block_id,
            'setting_name'  => 'languages',
            'setting_value' => 'fr',
        ]);
        $request = self::createRequest('POST', ['block_id' => (string) $block_id], attributes: ['tree' => $tree]);

        $this->expectException(HttpNotFoundException::class);
        try {
            $module->postAdminDeleteAction($request);
        } finally {
            self::assertSame('fr', DB::query(table: 'block_setting')->whereEqual('block_id', $block_id)->value('setting_value'));
        }
    }

    public function testStoryUsesLocalReturnUrlAndCanBeDeleted(): void
    {
        self::createDatabase();
        $trees  = new TreeService(new GedcomImportService());
        $tree   = $trees->create('first', 'First');
        $module = new StoriesModule(new HtmlService(), $trees);
        $module->setName('stories');
        DB::query(table: 'module')->insert(['module_name' => 'stories']);
        $request = self::createRequest('POST', params: [
            'xref'        => 'X1',
            'story_title' => 'Title',
            'story_body'  => 'Body',
            'url'         => 'https://example.org/',
        ], attributes: ['tree' => $tree]);

        $response = $module->postAdminEditAction($request);
        $admin    = route(ModuleAction::class, ['module' => 'stories', 'action' => 'Admin', 'tree' => $tree]);
        self::assertSame($admin, $response->getHeaderLine('Location'));
        $block_id = DB::query(table: 'block')->whereEqual('module_name', 'stories')->value('block_id');
        self::assertNotNull($block_id);

        $module->postAdminDeleteAction($request->withQueryParams(['block_id' => (string) $block_id]));
        self::assertSame(0, DB::query(table: 'block')->whereEqual('block_id', $block_id)->count());
        self::assertSame(0, DB::query(table: 'block_setting')->whereEqual('block_id', $block_id)->count());
    }
}
