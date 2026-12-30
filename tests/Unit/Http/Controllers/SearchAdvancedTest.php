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

use Fisharebest\Webtrees\Http\Controllers\SearchAdvanced;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

#[CoversClass(SearchAdvanced::class)]
class SearchAdvancedTest extends TestCase
{
    public function testAddFieldPreservesCriteriaWithoutSearching(): void
    {
        self::createDatabase();
        $tree_service = new TreeService(new GedcomImportService());
        $tree         = $tree_service->create('test', 'Test');
        $controller   = new SearchAdvanced(new SearchService($tree_service));
        Registry::container()->set(ModuleThemeInterface::class, self::createStub(ModuleThemeInterface::class));

        $request = self::createRequest(method: 'POST', params: [
            'fields'      => ['INDI:NAME:SURN' => 'Smith'],
            'modifiers'   => ['INDI:NAME:SURN' => 'BEGINS'],
            'other_field' => 'INDI:ADOP:DATE',
            'add_field'   => '1',
        ], attributes: ['tree' => $tree]);
        $location = $controller->post($request, $tree)->getHeaderLine('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $html = (string) $controller->get(self::createRequest(query: $query, attributes: ['tree' => $tree]), $tree)->getBody();
        self::assertStringContainsString('value="Smith"', $html);
        self::assertStringContainsString('value="BEGINS" selected', $html);
        self::assertStringContainsString('name="fields[INDI:ADOP:DATE]"', $html);
        self::assertStringNotContainsString('No results found.', $html);
    }
}
