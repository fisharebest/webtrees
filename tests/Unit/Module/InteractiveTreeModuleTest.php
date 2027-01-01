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

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\InteractiveTreeModule;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

use function json_decode;

use const JSON_THROW_ON_ERROR;

#[CoversClass(InteractiveTreeModule::class)]
class InteractiveTreeModuleTest extends TestCase
{
    #[TestWith(['pF1'])]
    #[TestWith(['pF1@c@extra'])]
    #[TestWith(['pF1@c" extra'])]
    public function testInvalidConnectorIsRejected(string $query): void
    {
        $request = self::createRequest(query: ['q' => $query], attributes: ['tree' => self::createUnrestrictedTreeStub()]);

        $this->expectException(HttpBadRequestException::class);
        (new InteractiveTreeModule())->getIndividualsAction($request);
    }

    public function testInvalidDetailsXrefIsRejected(): void
    {
        $request = self::createRequest(query: ['pid' => 'not an xref'], attributes: ['tree' => self::createUnrestrictedTreeStub()]);

        $this->expectException(HttpBadRequestException::class);
        (new InteractiveTreeModule())->getDetailsAction($request);
    }

    public function testParentConnectorsAreReturnedAsJson(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('tree', 'Tree');
        $import->importRecord("0 @I1@ INDI\n1 NAME John /Smith/\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I1@", $tree, true);
        $request = self::createRequest(query: ['q' => 'pF1@b;pF1@c;pF1@h;pF1@t'], attributes: ['tree' => $tree]);

        $response = (new InteractiveTreeModule())->getIndividualsAction($request);

        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $fragments = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($fragments);
        self::assertCount(4, $fragments);
        foreach (['b', 'c', 'h', 't'] as $index => $order) {
            self::assertStringContainsString('tv_vline_' . $order . '"', $fragments[$index]);
        }
    }
}
