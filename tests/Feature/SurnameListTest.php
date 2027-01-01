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

namespace Fisharebest\Webtrees\Tests\Feature;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\ParameterResolverInterface;
use Fisharebest\Webtrees\Http\Routing\RouteMatcher;
use Fisharebest\Webtrees\Http\Routing\UrlGenerator;
use Fisharebest\Webtrees\Module\ModuleMapProviderInterface;
use Fisharebest\Webtrees\Module\SurnameListModule;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

use function array_column;
use function html_entity_decode;
use function json_decode;
use function parse_str;
use function parse_url;
use function preg_match;
use function substr_count;

use const JSON_THROW_ON_ERROR;
use const PHP_URL_PATH;
use const PHP_URL_QUERY;

#[CoversClass(SurnameListModule::class)]
class SurnameListTest extends TestCase
{
    private SurnameListModule $module;
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        $modules = new ModuleService();
        $module  = $modules->findByName('surname_list', true);
        self::assertInstanceOf(SurnameListModule::class, $module);
        $module->setEnabled(true);
        $modules->bootModules(new WebtreesTheme());
        $this->module = $module;
        $resolver = Registry::container()->get(ParameterResolverInterface::class);
        Registry::container()->set(UrlGenerator::class, new UrlGenerator(Registry::routeFactory()->routeMap(), '', $resolver));

        $import = new GedcomImportService();
        $this->tree = (new TreeService($import))->create('demo', 'Demo');
        $import->importRecord("0 @I1@ INDI\n1 NAME Jan /de Groot/\n2 SURN Groot\n1 NAME Jan /van Groot/\n2 SURN Groot\n1 BIRT\n2 DATE 1899\n1 DEAT\n2 DATE 1920", $this->tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Ann /Smith/\n1 NAME Ann /Groot/\n2 TYPE married\n1 DEAT Y", $this->tree, true);
        $import->importRecord("0 @I3@ INDI\n1 NAME Jón Einarsson\n1 BIRT\n2 DATE 1850\n2 PLAC Hidden village\n2 RESN privacy\n1 DEAT Y", $this->tree, true);
        $import->importRecord("0 @I4@ INDI\n1 NAME Jean //\n1 DEAT Y", $this->tree, true);
    }

    /** @param array<string,string> $query */
    private function page(array $query): string
    {
        self::createRequest(attributes: ['tree' => $this->tree, 'rewrite_urls' => '1']);
        $url     = $this->module->listUrl($this->tree, $query);
        $matcher = new RouteMatcher(Registry::routeFactory()->routeMap(), Registry::container());
        $match   = $matcher->match((string) parse_url($url, PHP_URL_PATH));
        self::assertNotNull($match->route);
        unset($query['surname']);
        $request = self::createRequest(query: $query, attributes: ['tree' => $this->tree, 'rewrite_urls' => '1'] + $match->attributes)
            ->withAttribute('route', $match->route);

        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        return (string) $response->getBody();
    }

    public function testBranchesFollowParentChildLinksButNotMarriageAlone(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 DEAT Y\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Pat /White/\n1 BIRT\n2 DATE 1840\n1 DEAT Y\n1 FAMC @F1@\n1 FAMS @F2@", $this->tree, true);
        $import->importRecord("0 @I7@ INDI\n1 NAME Kim /White/\n1 DEAT Y\n1 FAMS @F2@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 WIFE @I5@\n1 CHIL @I6@", $this->tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I6@\n1 WIFE @I7@", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('This surname is recorded for 3 individuals. The records show 1 family branch.', $html);
        self::assertSame(1, preg_match('~id="wt-surname-branches"(.*?)</table>~s', $html, $matches));
        self::assertMatchesRegularExpression('~<a href="[^"]+">.*?Jo .*?</a>.*?data-order="2"~s', $matches[1]);
        self::assertStringNotContainsString('Pat ', $matches[1]);
        self::assertStringNotContainsString('Kim ', $matches[1]);
    }

    public function testBranchesOfferTheFullTableOnlyAboveTenEntries(): void
    {
        $import = new GedcomImportService();
        for ($index = 1; $index <= 11; ++$index) {
            $import->importRecord("0 @P$index@ INDI\n1 NAME Parent$index /White/\n1 DEAT Y\n1 FAMS @F$index@", $this->tree, true);
            $import->importRecord("0 @C$index@ INDI\n1 NAME Child /White/\n1 DEAT Y\n1 FAMC @F$index@", $this->tree, true);
            $extra_child = $index === 11 ? "\n1 CHIL @I5@" : '';
            $import->importRecord("0 @F$index@ FAM\n1 HUSB @P$index@\n1 CHIL @C$index@$extra_child", $this->tree, true);
            if ($index === 10) {
                self::assertStringNotContainsString('aria-controls="wt-surname-branches"', $this->page(['surname' => 'WHITE']));
            }
        }

        $import->importRecord("0 @I5@ INDI\n1 NAME Another /White/\n1 DEAT Y\n1 FAMC @F11@", $this->tree, true);
        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('aria-controls="wt-surname-branches" aria-expanded="false" data-wt-table-preview', $html);
        self::assertSame(1, preg_match('~id="wt-surname-branches".*?<tbody>(.*?)</tbody>~s', $html, $matches));
        self::assertSame(11, substr_count($matches[1], '<tr>'));
        self::assertMatchesRegularExpression('~Parent11 .*?width: 100%;.*?width: 66.67%;~s', $matches[1]);
    }

    public function testChartCountsVisibleEventsOnceAndKeepsEmptyDecades(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 DATE 1899\n1 DEAT\n2 DATE 1920\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Pat /White/\n1 DEAT Y\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 WIFE @I6@\n1 MARR\n2 DATE 1905\n2 RESN privacy\n1 MARR\n2 DATE 1919", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('aria-label="Births, marriages and deaths by decade"', $html);
        self::assertSame(1, preg_match('/data-wt-chart-data="([^"]+)"/', $html, $matches));
        $chart = json_decode(html_entity_decode($matches[1]), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['Births', 'Marriages', 'Deaths'], array_column($chart['datasets'], 'label'));
        self::assertSame([[1, 0, 0, 0], [0, 0, 1, 0], [0, 0, 0, 1]], array_column($chart['datasets'], 'data'));
    }

    public function testCompoundAndGivenNamesComeFromTheMatchingNameOnly(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Ana /Pérez Sánchez/\n2 SURN Pérez,Sánchez\n1 NAME Ana /Pérez/ /Sánchez/\n1 NAME Alice /Brown/\n1 NAME Ann /Pérez Smith/\n2 TYPE married\n2 SURN Pérez,Smith\n1 DEAT Y", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Ana /Pérez/\n1 DEAT Y", $this->tree, true);

        $html = $this->page(['surname' => 'PEREZ']);
        self::assertMatchesRegularExpression('~id="wt-surname-given-names".*?id="wt-surname-forms".*?id="wt-surname-compounds"~s', $html);
        foreach (['Given names', 'Recorded forms', 'Surnames recorded together'] as $title) {
            self::assertStringContainsString('<caption class="visually-hidden">' . $title . '</caption>', $html);
            self::assertMatchesRegularExpression('~<th scope="col"[^>]*>' . $title . '</th>~', $html);
            self::assertStringNotContainsString('>' . $title . '</h4>', $html);
        }
        self::assertMatchesRegularExpression('~/surname/SANCHEZ">\s*Pérez Sánchez\s*</a>\s*</td>\s*<td data-order="1">~', $html);
        self::assertStringNotContainsString('/surname/BROWN', $html);
        self::assertStringNotContainsString('/surname/SMITH', $html);
        self::assertMatchesRegularExpression('~>Ana</bdi></td>\s*<td data-order="2">~', $html);
        self::assertStringNotContainsString('>Alice</bdi>', $html);
        self::assertStringNotContainsString('>Ann</bdi>', $html);

        $html = $this->page(['surname' => 'PEREZ', 'married' => '1']);
        self::assertStringNotContainsString('/surname/SMITH', $html);
        self::assertStringNotContainsString('>Ann</bdi>', $html);
        self::assertStringNotContainsString('data-wt-married-only', $html);
    }

    public function testFamilyFiltersCountVisibleFamiliesOnceAfterIndividuals(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 DEAT Y\n1 FAMS @F1@\n1 FAMS @F2@\n1 FAMS @F3@", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Pat /White/\n1 DEAT Y\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 WIFE @I6@\n1 MARR\n2 PLAC York\n2 SOUR Register", $this->tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I5@", $this->tree, true);
        $import->importRecord("0 @F3@ FAM\n1 HUSB @I5@\n1 RESN privacy\n1 MARR Y", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertMatchesRegularExpression('~id="surname-individuals".*id="surname-families".*wt-table-family~s', $html);
        self::assertSame(2, substr_count($html, '<option value="">Research tasks</option>'));
        self::assertStringContainsString('value="marriage-date">Missing marriage date (1)', $html);
        self::assertStringContainsString('value="marriage-place" disabled>Missing place of marriage (0)', $html);
        self::assertStringContainsString('value="sources">No source citations (1)', $html);
        self::assertSame(1, substr_count($html, 'data-wt-tasks="marriage-date"'));
        self::assertSame(1, substr_count($html, 'data-wt-tasks="sources"'));
        self::assertStringNotContainsString('data-filter-value="YES"', $html);
        self::assertStringNotContainsString('data-filter-value="Y100"', $html);
        self::assertStringContainsString('data-filter-column="10" data-filter-value="U"', $html);
    }

    public function testIndividualFiltersUseEstimatedYearsWithoutNeedingMappedPlaces(): void
    {
        $this->tree->setPreference('MAX_ALIVE_AGE', '90');
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 DATE 1890\n1 DEAT Y", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Pat /White/\n1 BIRT\n2 DATE 1850\n2 RESN privacy\n1 DEAT Y", $this->tree, true);
        $import->importRecord("0 @I7@ INDI\n1 NAME Kim /White/\n1 BIRT\n2 DATE 1920\n1 DEAT\n2 DATE 1934", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('data-wt-alive-year', $html);
        self::assertStringContainsString('data-wt-research-task', $html);
        self::assertStringNotContainsString('data-filter-value="Y100"', $html);
        self::assertStringContainsString('data-wt-birth-year="1890" data-wt-death-year="1980"', $html);
        self::assertStringContainsString('data-wt-birth-year="1920" data-wt-death-year="1934"', $html);
        self::assertSame(2, substr_count($html, 'data-wt-birth-year='));
        self::assertStringContainsString('data-wt-tasks="birth-date birth-place death-date death-place sources"', $html);
    }

    public function testIndividualListShowsChangedNameOnceUnderEitherComponent(): void
    {
        (new GedcomImportService())->importRecord("0 @I5@ INDI\n1 NAME Jo /Williams/\n2 TYPE birth\n1 NAME Jo /Smith Williams/\n2 TYPE change\n2 SURN Smith,Williams\n1 DEAT Y", $this->tree, true);

        foreach (['WILLIAMS', 'SMITH'] as $surname) {
            $html = $this->page(['surname' => $surname]);
            self::assertSame(1, substr_count($html, '<span class="SURN">Smith Williams</span>'));
            self::assertSame(1, substr_count($html, '<span class="SURN">Williams</span>'));
        }
    }

    public function testGivenNamesOfferTheFullTableOnlyAboveTenEntries(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Ann Ben Cam Dan Eve Fay Gil Hal Ian Jo /White/\n1 DEAT Y", $this->tree, true);
        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringNotContainsString('data-wt-table-preview', $html);

        $import->importRecord("0 @I6@ INDI\n1 NAME Jo Kim /White/\n1 DEAT Y", $this->tree, true);
        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('aria-controls="wt-surname-given-names" aria-expanded="false" data-wt-table-preview', $html);
        self::assertMatchesRegularExpression('~id="wt-surname-given-names".*?<tbody>\s*<tr>\s*<td><bdi class="ut">Jo</bdi>~s', $html);
        self::assertMatchesRegularExpression('~>Jo</bdi>.*?width: 100%;.*?>Ann</bdi>.*?width: 50%;~s', $html);
    }

    public function testIndexLabelsComponentsSeparatelyAndSearchesRecordedForms(): void
    {
        (new GedcomImportService())->importRecord("0 @I5@ INDI\n1 NAME Juan /Pérez/ /Sánchez/\n1 DEAT Y", $this->tree, true);
        $html = $this->page([]);
        self::assertStringContainsString('Surname explorer', $html);
        self::assertStringNotContainsString('data-wt-table-preview', $html);
        self::assertMatchesRegularExpression('~data-search="[^"]*de Groot, van Groot"~', $html);
        self::assertStringContainsString('/tree/demo/surname/GROOT">Groot</a>', $html);
        self::assertStringContainsString('/tree/demo/surname/PEREZ">Pérez</a>', $html);
        self::assertStringContainsString('/tree/demo/surname/SANCHEZ">Sánchez</a>', $html);
        self::assertStringContainsString('Pérez Sánchez</h2>', $this->page(['surname' => 'PEREZ']));
        self::assertMatchesRegularExpression('~<tbody>\s*<tr>\s*<td [^>]*data-order="1" data-search="">\s*<a [^>]*href="[^"]*/tree/demo/surname" title="The individual did not have a surname.">— No surname</a>~', $html);
        self::assertMatchesRegularExpression('~<td [^>]*data-order="2" data-search="">\s*<a [^>]*href="[^"]*/surname/%40N.N.[^"]*" title="The individual’s surname is not known.">— Unknown surname</a>~', $html);
    }

    public function testMapCombinesEventsAndUsesRecordedCoordinatesFirst(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 PLAC York\n3 MAP\n4 LATI N53.96\n4 LONG W1.08\n1 DEAT\n2 PLAC Hull", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Sam /White/\n1 BIRT\n2 PLAC Hull\n1 DEAT\n2 PLAC Leeds", $this->tree, true);
        $import->importRecord("0 @I7@ INDI\n1 NAME Pat /White/\n1 BIRT\n2 PLAC Bath\n3 MAP\n4 LATI N51.38\n4 LONG W2.36\n1 DEAT Y", $this->tree, true);
        DB::query(table: 'place_location')->whereEqual('id', (new PlaceLocation('Hull'))->id())
            ->update(['latitude' => 53.75, 'longitude' => -0.33]);
        DB::query(table: 'place_location')->whereEqual('id', (new PlaceLocation('York'))->id())
            ->update(['latitude' => 54, 'longitude' => -1]);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringNotContainsString('data-wt-map-sidebar', $html);
        self::assertSame(1, preg_match('/data-wt-map-data="([^"]+)"/', $html, $matches));
        $data = json_decode(html_entity_decode($matches[1]), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['Hull', 'Bath', 'York'], array_column(array_column($data['features'], 'properties'), 'tooltip'));
        self::assertSame([-0.33, 53.75], $data['features'][0]['geometry']['coordinates']);
        self::assertStringContainsString('2 individuals', $data['features'][0]['properties']['summary']);
        self::assertStringContainsString('2 events', $data['features'][0]['properties']['summary']);
        self::assertSame([-1.08, 53.96], $data['features'][2]['geometry']['coordinates']);
        self::assertStringContainsString('<bdi>Leeds</bdi>', $html);
    }

    public function testMapCountsSharedFamilyEventsOnceAndOnlyMatchingPartners(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 DEAT Y\n1 FAMS @F1@\n1 FAMS @F2@\n1 RESI\n2 PLAC Bath\n1 CENS\n2 PLAC Bath\n1 OCCU\n2 PLAC Bath\n1 BAPM\n2 PLAC York", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Sam /White/\n1 DEAT Y\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @I7@ INDI\n1 NAME Pat /Green/\n1 DEAT Y\n1 FAMS @F2@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 WIFE @I6@\n1 MARR\n2 PLAC York\n1 DIV\n2 PLAC York\n2 RESN privacy", $this->tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I5@\n1 WIFE @I7@\n1 CENS\n2 PLAC Leeds\n1 RESI\n2 PLAC Leeds", $this->tree, true);
        foreach (['York', 'Bath'] as $place) {
            DB::query(table: 'place_location')->whereEqual('id', (new PlaceLocation($place))->id())
                ->update(['latitude' => 54, 'longitude' => -1]);
        }

        $html = $this->page(['surname' => 'WHITE']);
        self::assertSame(1, preg_match('/data-wt-map-data="([^"]+)"/', $html, $matches));
        $data = json_decode(html_entity_decode($matches[1]), true, 512, JSON_THROW_ON_ERROR);
        $properties = array_column($data['features'], 'properties');
        self::assertSame(['York', 'Bath'], array_column($properties, 'tooltip'));
        self::assertStringContainsString('2 individuals', $properties[0]['summary']);
        self::assertStringContainsString('2 events', $properties[0]['summary']);
        self::assertStringContainsString('1 individual', $properties[1]['summary']);
        self::assertStringContainsString('3 events', $properties[1]['summary']);
        self::assertMatchesRegularExpression('~<bdi>Leeds</bdi>\s*</td>\s*<td data-order="1">1</td>\s*<td data-order="2">2</td>~', $html);
    }

    public function testMarriedOnlySurnameIsDiscoverableThroughTheIndexFilter(): void
    {
        (new GedcomImportService())->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 NAME Jo /Brown/\n2 TYPE married\n1 DEAT Y", $this->tree, true);

        $html = $this->page([]);
        self::assertStringNotContainsString('/surname/BROWN', $html);
        self::assertStringContainsString('data-wt-married', $html);

        $html = $this->page(['fragment' => '1', 'married' => '1']);
        self::assertStringNotContainsString('<header', $html);
        self::assertStringContainsString('/surname/BROWN?married=1', $html);
        self::assertMatchesRegularExpression('~/surname/GROOT\?married=1">[^<]+</a>\s*</td>\s*<td data-order="2">~', $html);

        $html = $this->page(['surname' => 'BROWN', 'married' => '1']);
        self::assertStringContainsString('0 individuals', $html);
        self::assertStringContainsString('wt-table-individual', $html);
        self::assertStringContainsString('data-wt-married-only', $html);
        self::assertStringNotContainsString('id="surname-names"', $html);
    }

    public function testMissingSurnameIsNotAnEmptyIndex(): void
    {
        $this->expectException(HttpNotFoundException::class);
        $this->page(['surname' => 'MISSING']);
    }

    public function testNoSurnameIsDistinctFromUnknown(): void
    {
        $html = $this->page(['surname' => '']);
        self::assertStringContainsString('1 individual has no surname.', $html);
        self::assertStringNotContainsString('data-wt-married', $html);
        self::assertStringContainsString('Jón Einarsson', $html);
        self::assertStringNotContainsString('Jean', $html);
        self::assertStringNotContainsString('data-wt-chart-type="column"', $html);
        self::assertStringNotContainsString('Hidden village', $html);
        self::assertStringNotContainsString('wt-surname-partners', $html);
        self::assertStringNotContainsString('href="#surname-distribution"', $html);
        self::assertStringNotContainsString('href="#surname-families"', $html);
        self::assertStringContainsString('href="#surname-individuals"', $html);
        self::assertDoesNotMatchRegularExpression('~id="wt-surname-given-names"[^>]*wt-datatables~', $html);
        self::assertStringNotContainsString('data-wt-map-data', $html);
    }

    public function testPartnerSurnamesCountDistinctVisiblePartners(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Sam /White/\n1 DEAT Y\n1 FAMS @F1@\n1 FAMS @F2@\n1 FAMS @F3@", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Jo /de Groot/\n2 SURN Groot\n1 NAME Jo /van Groot/\n2 SURN Groot\n1 NAME Jo /Black/\n2 TYPE married\n1 DEAT Y\n1 FAMS @F1@\n1 FAMS @F2@", $this->tree, true);
        $import->importRecord("0 @I7@ INDI\n1 NAME Pat /Green/\n1 DEAT Y\n1 FAMS @F3@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 WIFE @I6@", $this->tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I5@\n1 WIFE @I6@", $this->tree, true);
        $import->importRecord("0 @F3@ FAM\n1 HUSB @I5@\n1 WIFE @I7@\n1 RESN privacy", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertMatchesRegularExpression('~/surname/GROOT">\s*de Groot, van Groot\s*</a>\s*</td>\s*<td data-order="1">.*?width: 100%;.*?<a [^>]*>1</a>~s', $html);
        self::assertStringContainsString('/surname/WHITE?partner=GROOT', $html);
        self::assertStringContainsString('>Other surnames of partners</th>', $html);
        self::assertMatchesRegularExpression('~href="#surname-connections"[^>]*>\s*Connections\s*</a>~', $html);
        self::assertStringNotContainsString('/surname/BLACK', $html);
        self::assertStringNotContainsString('/surname/GREEN', $html);

        $html = $this->page(['surname' => 'WHITE', 'married' => '1']);
        self::assertStringNotContainsString('/surname/BLACK', $html);

        $html = $this->page(['surname' => 'WHITE', 'partner' => 'GROOT', 'married' => '1']);
        self::assertStringContainsString('2 families', $html);
        self::assertStringContainsString('/surname/WHITE"', $html);
        self::assertStringNotContainsString('Green', $html);

        $this->expectException(HttpNotFoundException::class);
        $this->page(['surname' => 'WHITE', 'partner' => 'GREEN']);
    }

    public function testPlacesWithoutMapProviders(): void
    {
        foreach ((new ModuleService())->findByInterface(ModuleMapProviderInterface::class) as $provider) {
            $provider->setEnabled(false);
        }

        (new GedcomImportService())->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 DATE 1800\n2 PLAC York\n3 MAP\n4 LATI N53.96\n4 LONG W1.08\n1 DEAT Y", $this->tree, true);
        $html = $this->page(['surname' => 'WHITE']);

        self::assertStringNotContainsString('data-wt-map-data', $html);
        self::assertStringNotContainsString('data-wt-surname-periods', $html);
        self::assertStringContainsString('<bdi>York</bdi>', $html);
    }

    public function testPopulationExtendsMappedMarriageAcrossEstimatedLifespan(): void
    {
        $this->tree->setPreference('MAX_ALIVE_AGE', '85');
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 DEAT Y\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 MARR\n2 DATE 1840\n2 PLAC York\n3 MAP\n4 LATI N53.96\n4 LONG W1.08", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('data-wt-surname-periods="[[1810,1895,53.96,-1.08]]"', $html);
        self::assertMatchesRegularExpression('~data-wt-play.*?id="wt-surname-year" aria-label="Year".*?<output for="wt-surname-year"[^>]*>1810</output>~s', $html);
        self::assertStringNotContainsString('data-wt-population', $html);
    }

    public function testPopulationUsesBurialAsEstimatedDeath(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 RESI\n2 DATE 1810\n2 PLAC York\n3 MAP\n4 LATI N53.96\n4 LONG W1.08\n1 CENS\n2 DATE 1841\n1 DEAT Y\n1 BURI\n2 DATE 1850\n2 PLAC Bath\n1 CHAN\n2 DATE 2020", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('data-wt-surname-periods="[[1790,1850,53.96,-1.08]]"', $html);
        self::assertStringContainsString('data-wt-places-tab-map', $html);
        self::assertStringContainsString('id="surname-events-tab"', $html);
        self::assertStringContainsString('<bdi>Bath</bdi>', $html);
    }

    public function testPopulationAndLocationsUseSeparateTabs(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 DATE 1810\n2 PLAC York\n3 MAP\n4 LATI N53.96\n4 LONG W1.08\n1 DEAT Y", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertStringContainsString('href="#surname-distribution"', $html);
        self::assertStringContainsString('data-bs-target="#surname-population"', $html);
        self::assertStringContainsString('data-bs-target="#surname-events"', $html);
        self::assertStringContainsString('data-wt-surname-periods=', $html);
    }

    public function testRecordedFormsExcludePrivateIndividuals(): void
    {
        $this->tree->setPreference('SHOW_LIVING_NAMES', '2');
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Pat /von Groot/\n2 SURN Groot\n1 BIRT\n2 DATE 2020", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Jo /Brown/\n1 BIRT\n2 DATE 2020", $this->tree, true);

        $html = $this->page(['surname' => 'GROOT']);
        self::assertStringNotContainsString('von Groot', $html);

        $html = $this->page(['surname' => 'BROWN']);
        self::assertStringContainsString('0 individuals', $html);
        self::assertStringNotContainsString('Recorded forms', $html);
    }

    public function testResearchTasksCountMatchingIndividualsInTheFilter(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 DATE 1800\n2 SOUR Parish register\n1 DEAT Y", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Pat /White/\n1 DEAT\n2 DATE 1870", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE', 'married' => '1']);
        self::assertStringNotContainsString('surname-research', $html);
        self::assertStringContainsString('value="sources">No source citations (1)', $html);
        self::assertStringContainsString('data-wt-tasks="birth-place death-date death-place"', $html);
        self::assertStringContainsString('data-wt-tasks="birth-date birth-place death-place sources"', $html);
        self::assertStringContainsString('value="birth-date">Missing birth date (1)', $html);
        self::assertStringContainsString('value="death-date">Missing death date (1)', $html);
        self::assertStringContainsString('value="birth-place">Missing birthplace (2)', $html);
    }

    public function testStatisticsUseDatedPlacesAndCountSharedFamiliesOnce(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 DATE 1800\n1 DEAT Y\n1 FAMS @F1@\n1 FAMS @F2@", $this->tree, true);
        $import->importRecord("0 @I6@ INDI\n1 NAME Pat /White/\n1 BIRT\n2 DATE 1810\n2 PLAC York\n1 DEAT Y\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 WIFE @I6@\n1 NCHI 3\n1 RESI\n2 DATE 1825\n2 PLAC London", $this->tree, true);
        $import->importRecord("0 @F2@ FAM\n1 HUSB @I5@\n1 NCHI 0", $this->tree, true);

        $html = $this->page(['surname' => 'WHITE']);
        self::assertMatchesRegularExpression('~earliest recorded birth was that of .*?Jo .*?1800~s', $html);
        self::assertMatchesRegularExpression('~earliest recorded place was .*?York.*?1810~s', $html);
        self::assertStringContainsString('2 families, with an average of 1.5 children', $html);
    }

    public function testSurnamePageLimitsMarriedNamesToTheIndividualsTable(): void
    {
        $import = new GedcomImportService();
        $import->importRecord("0 @I5@ INDI\n1 NAME Pat /Brown/\n1 NAME Pat /Groot/\n2 TYPE married\n1 BIRT\n2 DATE 1725\n1 DEAT Y\n1 FAMS @F1@", $this->tree, true);
        $import->importRecord("0 @F1@ FAM\n1 WIFE @I5@", $this->tree, true);

        $html = $this->page(['surname' => 'GROOT']);
        self::assertMatchesRegularExpression('~<h2 id="surname-overview"[^>]*>.*?</h2>\s*<nav id="surname-navigation".*?</nav>\s*<p[^>]*>This surname is recorded~s', $html);
        self::assertStringContainsString('data-bs-spy="scroll" data-bs-target="#surname-navigation"', $html);
        self::assertMatchesRegularExpression('~id="surname-individuals".*data-wt-married [^>]*autocomplete="off"\s*>.*Include married names \(\+2\)~s', $html);
        self::assertStringContainsString('Recorded forms', $html);
        self::assertStringContainsString('This surname is recorded for 1 individual. It appears in 2 different forms. The earliest recorded birth', $html);
        self::assertMatchesRegularExpression('~>van Groot</bdi></td>\s*<td data-order="1">~', $html);
        self::assertStringContainsString('Jan', $html);
        self::assertSame(2, substr_count($html, 'data-wt-married-only'));

        $html = $this->page(['surname' => 'GROOT', 'married' => '1']);
        self::assertMatchesRegularExpression('~data-wt-married [^>]*checked~', $html);
        self::assertStringContainsString('1 individual', $html);
        self::assertStringNotContainsString('id="surname-families"', $html);
        self::assertStringNotContainsString('>Ann</bdi>', $html);
        self::assertMatchesRegularExpression('~earliest recorded birth was that of .*?Jan .*?1899~s', $html);
        self::assertStringContainsString('Ann ', $html);
    }

    public function testSurnameRouteRoundTripsEncodedNamesWithoutUrlRewriting(): void
    {
        self::createRequest(attributes: ['tree' => $this->tree]);
        $url = $this->module->listUrl($this->tree, ['surname' => 'DE PÉREZ']);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame(['route' => '/tree/demo/surname/DE%20P%C3%89REZ'], $query);

        $matcher = new RouteMatcher(Registry::routeFactory()->routeMap(), Registry::container());
        $match   = $matcher->match($query['route']);
        self::assertNotNull($match->route);
        self::assertSame($this->module, Registry::container()->get($match->route->controller));
        self::assertSame('DE PÉREZ', $match->attributes['surname']);
    }
}
