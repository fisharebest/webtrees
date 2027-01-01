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

use DOMDocument;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\TimelineChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

use function route;

#[CoversClass(TimelineChartModule::class)]
class TimelineChartModuleTest extends TestCase
{
    private function chartHtml(Tree $tree): string
    {
        $module = new class () extends TimelineChartModule {
            public function chartHtml(Tree $tree): string
            {
                return (string) $this->chart($tree, ['I1'], 10)->getBody();
            }
        };

        return $module->chartHtml($tree);
    }

    public function testAddingAnIndividualKeepsTheExistingTimeline(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('timeline', 'Timeline');
        $import->importRecord("0 @I2@ INDI\n1 DEAT Y", $tree, true);
        (new TimelineChartModule())->boot();
        $request = self::createRequest('POST', query: ['xrefs' => [1 => 'I1', 3 => 'I1']], params: ['add' => 'I2'], attributes: ['tree' => $tree, 'scale' => '20'])
            ->withAttribute('route', new Route('/', TimelineChartModule::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame(route(TimelineChartModule::class, ['tree' => $tree, 'scale' => 20, 'xrefs' => ['I1', 'I2']]), $response->getHeaderLine('Location'));
    }

    public function testAddingAnIndividualRejectsInvalidScale(): void
    {
        self::createDatabase();
        $tree = Registry::container()->get(TreeService::class)->create('timeline', 'Timeline');
        $individual = Registry::individualFactory()->make('X1', $tree);
        self::assertNotNull($individual);

        $this->expectException(HttpBadRequestException::class);
        (new TimelineChartModule())->post($tree, 0, $individual);
    }

    public function testCoincidentEventsShareAnAnchorButNotALabelPosition(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree = (new TreeService($import))->create('timeline', 'Timeline');
        $import->importRecord("0 @I1@ INDI\n1 BIRT\n2 DATE 29 FEB 1904\n1 CHR\n2 DATE @#DJULIAN@ 16 FEB 1904\n1 DEAT\n2 DATE 1 MAR 1904", $tree, true);

        $document = new DOMDocument();
        $document->loadHTML($this->chartHtml($tree));
        $chart = $document->getElementById('timeline_chart');
        $cursor = $document->getElementById('agebox0');
        $birth_event = $document->getElementById('fact0');
        $christening = $document->getElementById('fact1');
        $death = $document->getElementById('fact2');
        self::assertNotNull($chart);
        self::assertNotNull($cursor);
        self::assertNotNull($birth_event);
        self::assertNotNull($christening);
        self::assertNotNull($death);

        $scale = (float) $chart->getAttribute('data-wt-timeline-pixels-per-day');
        $birth = (int) $cursor->getAttribute('data-wt-timeline-birth-day') - (int) $chart->getAttribute('data-wt-timeline-base-day');
        self::assertEqualsWithDelta($birth * $scale, (float) $birth_event->getAttribute('data-wt-timeline-mean-y'), 0.000001);
        self::assertSame($birth_event->getAttribute('data-wt-timeline-mean-y'), $christening->getAttribute('data-wt-timeline-mean-y'));
        self::assertNotSame($birth_event->getAttribute('style'), $christening->getAttribute('style'));
        self::assertEqualsWithDelta(($birth + 1) * $scale, (float) $death->getAttribute('data-wt-timeline-mean-y'), 0.000001);
    }

    public function testMarriageOnlyLabelsSpousesWithCalculatedAges(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('timeline', 'Timeline');
        $import->importRecord("0 @I1@ INDI\n1 SEX M\n1 BIRT\n2 DATE 1800\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 SEX F\n1 BIRT\n2 DATE BEF 1800\n1 DEAT Y\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 MARR\n2 DATE 1830", $tree, true);

        $html = $this->chartHtml($tree);

        self::assertStringContainsString('Husband’s age 30 years', $html);
        self::assertStringNotContainsString('Wife’s age', $html);
    }
}
