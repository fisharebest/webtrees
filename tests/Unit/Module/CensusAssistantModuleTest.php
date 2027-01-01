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

use Fisharebest\Webtrees\Census\CensusInterface;
use Fisharebest\Webtrees\Census\CensusOfEngland1921;
use Fisharebest\Webtrees\Census\CensusOfIreland;
use Fisharebest\Webtrees\Census\CensusOfUnitedStates1790;
use Fisharebest\Webtrees\Census\CensusTranscript;
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Factories\CacheFactory;
use Fisharebest\Webtrees\Http\Controllers\AutoCompletePlace;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\CensusAssistantModule;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

use function array_fill;
use function array_keys;
use function array_map;
use function count;
use function preg_match_all;
use function route;
use function substr_count;
use function view;

#[CoversClass(CensusAssistantModule::class)]
#[CoversClass(CensusTranscript::class)]
class CensusAssistantModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(CensusAssistantModule::class));
    }

    public function testEngland1921ChildAges(): void
    {
        $module  = new CensusAssistantModule();
        $census  = new CensusOfEngland1921();
        $request = self::createRequest(HttpRequestMethod::POST->value)->withParsedBody([
            'census' => $census::class,
        ]);

        $header = (string) $module->postCensusHeaderAction($request)->getBody();
        $row    = $module->censusTableEmptyRow($census);

        self::assertSame('19 JUN 1921', $census->censusDate());
        self::assertStringContainsString('>Children</th>', $header);
        self::assertStringContainsString('>Ages</th>', $header);
        self::assertStringContainsString('name="census[xrefs][]"', $row);
        self::assertStringContainsString('name="census[columns][0][]"', $row);
        self::assertSame(14, substr_count($row, 'type="text"'));
    }

    public function testIrishCensusSchedules(): void
    {
        $module    = new CensusAssistantModule();
        $schedules = [
            '1821'        => ['House', 'Storeys', 'Name', 'Relation', 'Age', 'Occupation', 'Acres', 'Observations'],
            '1831'        => ['Name', 'Townland', 'House', 'Families', 'FamilyM', 'FamilyF', 'ServantsM', 'ServantsF', 'Total', 'Est', 'RC', 'Presb', 'Other', 'Observations'],
            '06 JUN 1841' => ['Forenames', 'Surname', 'Years', 'Months', 'Sex', 'Relation', 'Condition', 'Married', 'Occupation', 'Education', 'Birthplace'],
            '30 MAR 1851' => ['Forenames', 'Surname', 'Years', 'Months', 'Sex', 'Relation', 'Condition', 'Married', 'Occupation', 'Education', 'Birthplace', 'Infirm'],
            '31 MAR 1901' => ['Forenames', 'Surname', 'Relation', 'Religion', 'Education', 'Years', 'Months', 'Sex', 'Occupation', 'Condition', 'Birthplace', 'Irish', 'Infirm'],
            '02 APR 1911' => ['Forenames', 'Surname', 'Relation', 'Religion', 'Education', 'AgeM', 'AgeF', 'Occupation', 'Condition', 'YrM', 'ChA', 'ChL', 'Birthplace', 'Irish', 'Infirm'],
            '18 APR 1926' => ['Name', 'Relation', 'Years', 'Months', 'Sex', 'Condition', 'Birthplace', 'Irish', 'Religion', 'Occupation', 'Employment', 'YrM', 'MoM', 'ChA', 'Under16'],
        ];

        $censuses = (new CensusOfIreland())->allCensusDates();
        $dates    = array_map(static fn (CensusInterface $census): string => $census->censusDate(), $censuses);

        self::assertSame(array_map('strval', array_keys($schedules)), $dates);

        foreach ($censuses as $census) {
            $request = self::createRequest(HttpRequestMethod::POST->value)->withParsedBody([
                'census' => $census::class,
            ]);
            $header = (string) $module->postCensusHeaderAction($request)->getBody();
            preg_match_all('/<th class="wt-census-assistant-field"[^>]*>([^<]*)<\\/th>/', $header, $matches);

            self::assertSame($schedules[$census->censusDate()], $matches[1]);
            self::assertSame(count($matches[1]), substr_count($module->censusTableEmptyRow($census), 'type="text"'));
        }
    }

    public function testPlaceSuggestionsUseTheIndividualsTree(): void
    {
        self::createDatabase();
        $tree       = (new TreeService(new GedcomImportService()))->create('test-tree', 'Test tree');
        $individual = new Individual('I1', "0 @I1@ INDI\n1 NAME Jo /Smith/\n1 DEAT Y", null, $tree);
        $html       = view('modules/census-assistant', ['individual' => $individual]);
        $url        = route(AutoCompletePlace::class, ['tree' => $tree]);

        self::assertStringContainsString('data-wt-autocomplete-url="' . $url . '"', $html);
    }

    public function testPostCensusHeaderAcceptsOfferedCensus(): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value)->withParsedBody([
            'census' => CensusOfUnitedStates1790::class,
        ]);

        $response = (new CensusAssistantModule())->postCensusHeaderAction($request);

        self::assertStringContainsString('wt-census-assistant-row', (string) $response->getBody());
    }

    public function testPostCensusHeaderRejectsNonCensusClass(): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => CacheFactory::class,
        ]);

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->postCensusHeaderAction($request);
    }

    public function testPostCensusHeaderRejectsUnknownClass(): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => 'NonexistentCensus',
        ]);

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->postCensusHeaderAction($request);
    }

    public function testPostCensusIndividualAcceptsOfferedCensus(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('test-tree', 'Test tree');
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => CensusOfUnitedStates1790::class,
        ], attributes: ['tree' => $tree]);

        $response = (new CensusAssistantModule())->postCensusIndividualAction($request);

        self::assertStringContainsString('wt-census-assistant-row', (string) $response->getBody());
    }

    #[TestWith(['xref'])]
    #[TestWith(['head'])]
    public function testPostCensusIndividualRejectsMalformedXref(string $name): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => CensusOfUnitedStates1790::class,
            $name    => 'invalid xref',
        ], attributes: ['tree' => self::createUnrestrictedTreeStub()]);

        $this->expectException(HttpBadRequestException::class);
        (new CensusAssistantModule())->postCensusIndividualAction($request);
    }

    public function testPostCensusIndividualRejectsNonCensusClass(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('test-tree', 'Test tree');
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => CacheFactory::class,
        ], attributes: ['tree' => $tree]);

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->postCensusIndividualAction($request);
    }

    public function testUnusedAssistantDoesNotChangeFact(): void
    {
        $module = new CensusAssistantModule();
        $data   = ['class' => '', 'title' => '', 'place' => '', 'citation' => '', 'notes' => ''];
        self::assertSame('1 CENS', $module->updateCensusAssistant($data, self::createStub(Individual::class), 'new', '1 CENS', false));
    }

    /** @param array<string,mixed> $invalid */
    #[TestWith([['class' => CacheFactory::class]])]
    #[TestWith([['title' => ['nested']]])]
    #[TestWith([['xrefs' => ['bad xref']]])]
    #[TestWith([['xrefs' => ['I1', 'I2']]])]
    #[TestWith([['columns' => [['only one column']]]])]
    public function testUpdateCensusAssistantRejectsInvalidTranscript(array $invalid): void
    {
        $census = new CensusOfUnitedStates1790();
        $data   = $invalid + [
            'class'    => $census::class,
            'title'    => '',
            'place'    => '',
            'citation' => '',
            'notes'    => '',
            'xrefs'    => ['I1'],
            'columns'  => array_fill(0, count($census->columns()), ['']),
        ];

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->updateCensusAssistant($data, self::createStub(Individual::class), 'new', "1 CENS\n2 DATE 1790", false);
    }
}
