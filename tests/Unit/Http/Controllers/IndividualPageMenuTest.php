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
use Fisharebest\Webtrees\Http\Controllers\IndividualPage;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function view;

#[CoversClass(IndividualPage::class)]
class IndividualPageMenuTest extends TestCase
{
    private Individual|null $individual = null;

    public function testModuleMenuItemsFollowTheBuiltInEntries(): void
    {
        $html = $this->menu(new Collection([
            new Menu('Ask a relative', 'https://example.com/ask', 'menu-ask', ['data-wt-example' => 'yes']),
        ]));

        self::assertStringContainsString('href="https://example.com/ask"', $html);
        self::assertStringContainsString('class="dropdown-item menu-ask"', $html);
        self::assertStringContainsString('data-wt-example="yes"', $html);
        self::assertStringContainsString('Ask a relative', $html);
        self::assertGreaterThan(strpos($html, 'Delete'), strpos($html, 'Ask a relative'));
    }

    public function testNoModuleMenuItems(): void
    {
        $with    = $this->menu(new Collection([new Menu('Ask a relative', '#')]));
        $without = $this->menu(new Collection());

        self::assertStringNotContainsString('Ask a relative', $without);
        self::assertSame(substr_count($with, 'dropdown-divider') - 1, substr_count($without, 'dropdown-divider'));
    }

    /**
     * @param Collection<Menu> $module_menu_items
     */
    private function menu(Collection $module_menu_items): string
    {
        if ($this->individual === null) {
            self::createDatabase();

            $tree             = (new TreeService(new GedcomImportService()))->create('test-tree', 'Test tree');
            $this->individual = new Individual('I1', "0 @I1@ INDI\n1 NAME Jo /Smith/", null, $tree);
        }

        return view('individual-page-menu', [
            'can_edit_raw'      => false,
            'can_upload_media'  => false,
            'clipboard_facts'   => new Collection(),
            'module_menu_items' => $module_menu_items,
            'record'            => $this->individual,
            'shares'            => new Collection(),
        ]);
    }
}
