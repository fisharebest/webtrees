<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2025 webtrees development team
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

namespace Fisharebest\Webtrees\Http\RequestHandlers;

use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\TestCase;

use function e;
use function json_decode;
use function view;

/**
 * @covers \Fisharebest\Webtrees\Http\RequestHandlers\TomSelectIndividual
 */
class TomSelectIndividualTest extends TestCase
{
    protected static bool $uses_database = true;

    public function testClass(): void
    {
        self::assertTrue(class_exists(TomSelectIndividual::class));
    }

    public function testPreselectedAndSearchLabelsKeepFormattingSeparateFromText(): void
    {
        $import_service = new GedcomImportService();
        $tree_service   = new TreeService($import_service);
        $tree           = $tree_service->create('test', 'Test tree');
        $import_service->importRecord("0 @I1@ INDI\n1 NAME Jo <Lee> & Sam /Smith/\n1 DEAT Y", $tree, true);

        $handler  = new TomSelectIndividual(new SearchService($tree_service));
        $request  = self::createRequest()->withAttribute('tree', $tree)->withQueryParams(['at' => '', 'query' => 'I1']);
        $response = $handler->handle($request);

        /** @var array{data:list<array{text:string,wtHtml:string}>} $result */
        $result = json_decode((string) $response->getBody(), true);
        $option = $result['data'][0];
        $select = view('components/select-individual', [
            'individual' => Registry::individualFactory()->make('I1', $tree),
            'name'       => 'xref',
            'tree'       => $tree,
        ]);

        self::assertStringContainsString('<Lee> & Sam', $option['text']);
        self::assertStringContainsString('&lt;Lee&gt; &amp; Sam', $option['wtHtml']);
        self::assertStringContainsString('data-wt-html="' . e($option['wtHtml']) . '"', $select);
    }
}
