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
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\FanChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(FanChartModule::class)]
class FanChartModuleTest extends TestCase
{
    #[TestWith(['2', '9', '500', true])]
    #[TestWith(['1', '4', '100', false])]
    #[TestWith(['3', '10', '100', false])]
    #[TestWith(['3', '4', '49', false])]
    public function testSubmittedOptionsReplaceRouteValues(string $style, string $generations, string $width, bool $valid): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('chart', 'Chart');
        $import->importRecord("0 @I2@ INDI\n1 DEAT Y", $tree, true);
        Registry::container()->get(FanChartModule::class)->boot();
        $request = self::createRequest('POST', params: [
            'new_individual'  => 'I2',
            'new_style'       => $style,
            'new_generations' => $generations,
            'new_width'       => $width,
        ], attributes: [
            'tree'         => $tree,
            'individual'   => 'I1',
            'style'        => '3',
            'generations'  => '4',
            'width'        => '100',
            'rewrite_urls' => '1',
        ])->withAttribute('route', new Route('/', FanChartModule::class));

        if (!$valid) {
            $this->expectException(HttpBadRequestException::class);
        }

        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
        self::assertStringEndsWith('/fan-chart-2-9-500/I2', $response->getHeaderLine('Location'));
    }
}
