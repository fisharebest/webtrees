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

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\TestCase;

use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * @covers \Fisharebest\Webtrees\Module\InteractiveTreeModule
 */
class InteractiveTreeModuleTest extends TestCase
{
    protected static bool $uses_database = true;

    /**
     * @testWith ["pF1", "tv"]
     *           ["pF1@c@extra", "tv"]
     *           ["pF1@c\" extra", "tv"]
     *           ["pF1@c", "tv\" extra"]
     *           ["pF1@c", "tv.other"]
     */
    public function testInvalidTreeRequestIsRejected(string $query, string $instance): void
    {
        $tree    = (new TreeService(new GedcomImportService()))->create('tree', 'Tree');
        $request = self::createRequest('GET', ['q' => $query, 'instance' => $instance], [], [], ['tree' => $tree]);

        $this->expectException(HttpBadRequestException::class);
        (new InteractiveTreeModule())->getIndividualsAction($request);
    }

    /**
     * @testWith ["tv"]
     *           ["tvTab"]
     */
    public function testParentConnectorsAreReturnedAsJson(string $instance): void
    {
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('tree', 'Tree');
        $import->importRecord("0 @I1@ INDI\n1 NAME John /Smith/\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I1@", $tree, true);
        $query   = ['q' => 'pF1@b;pF1@c;pF1@h;pF1@t', 'instance' => $instance];
        $request = self::createRequest('GET', $query, [], [], ['tree' => $tree]);

        $response = (new InteractiveTreeModule())->getIndividualsAction($request);

        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $fragments = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($fragments);
        self::assertCount(4, $fragments);
        foreach (['b', 'c', 'h', 't'] as $index => $order) {
            self::assertIsString($fragments[$index]);
            self::assertStringContainsString('tv_vline_' . $order . '"', $fragments[$index]);
            self::assertStringContainsString('onclick="' . $instance . 'Handler.expandBox(', $fragments[$index]);
        }
    }
}
