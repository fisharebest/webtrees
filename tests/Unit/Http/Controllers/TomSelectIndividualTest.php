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

use Fisharebest\Webtrees\Http\Controllers\TomSelectIndividual;
use Fisharebest\Webtrees\Http\Controllers\TomSelectRelatives;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\RelationshipService;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Validate;
use PHPUnit\Framework\Attributes\CoversClass;

use function array_column;
use function e;
use function json_decode;
use function route;
use function substr_count;
use function view;

#[CoversClass(TomSelectIndividual::class)]
#[CoversClass(TomSelectRelatives::class)]
class TomSelectIndividualTest extends TestCase
{
    public function testAssociateAndCensusPickersUseTheEditedRecord(): void
    {
        self::createDatabase();
        $tree       = (new TreeService(new GedcomImportService()))->create('test', 'Test tree');
        $individual = new Individual('I1', "0 @I1@ INDI\n1 NAME Jo /Smith/\n1 DEAT Y", null, $tree);
        $fields     = view('edit/edit-gedcom-fields', [
            'gedcom'    => "1 ASSO\n1 ALIA",
            'hierarchy' => ['INDI'],
            'prefix'    => '',
            'record'    => $individual,
            'show_all'  => true,
            'tree'      => $tree,
        ]);
        $assistant = view('modules/census-assistant', ['individual' => $individual]);

        $associate_url = route(TomSelectRelatives::class, ['tree' => $tree, 'record' => $individual, 'at' => '@']);
        $household_url = route(TomSelectRelatives::class, ['tree' => $tree, 'record' => $individual, 'at' => '']);

        self::assertSame(1, substr_count($fields, 'data-wt-relatives-url='));
        self::assertStringContainsString('data-wt-relatives-url="' . e($associate_url) . '"', $fields);
        self::assertStringContainsString('data-wt-relatives-url="' . e($household_url) . '"', $assistant);
    }

    public function testClass(): void
    {
        self::assertTrue(class_exists(TomSelectIndividual::class));
    }

    public function testInvalidXrefDelimiterIsRejected(): void
    {
        self::createDatabase();
        $trees = new TreeService(new GedcomImportService());
        $tree  = $trees->create('test', 'Test tree');
        $controller = new TomSelectIndividual(new SearchService($trees), new Validate());

        $this->expectException(HttpBadRequestException::class);
        $controller->get($tree, '#', '');
    }

    public function testPreselectedAndSearchLabelsKeepFormattingSeparateFromText(): void
    {
        self::createDatabase();
        $import_service = new GedcomImportService();
        $tree_service   = new TreeService($import_service);
        $tree           = $tree_service->create('test', 'Test tree');
        $import_service->importRecord("0 @I1@ INDI\n1 NAME Jo <Lee> & Sam /Smith/\n1 DEAT Y", $tree, true);

        $controller = new TomSelectIndividual(new SearchService($tree_service), new Validate());
        $response   = $controller->get($tree, '', 'I1');
        $option     = json_decode((string) $response->getBody(), true)['data'][0];
        $select     = view('components/select-individual', [
            'individual' => Registry::individualFactory()->make('I1', $tree),
            'name'       => 'xref',
            'tree'       => $tree,
        ]);

        self::assertStringContainsString('<Lee> & Sam', $option['text']);
        self::assertStringContainsString('&lt;Lee&gt; &amp; Sam', $option['wtHtml']);
        self::assertStringContainsString('data-wt-html="' . e($option['wtHtml']) . '"', $select);
    }

    public function testRelativesForIndividualAndFamilyEvents(): void
    {
        self::createDatabase();
        $import_service = new GedcomImportService();
        $tree           = (new TreeService($import_service))->create('test', 'Test tree');

        $records = [
            "0 @I1@ INDI\n1 NAME Arthur /Smith/\n1 SEX M\n1 DEAT Y\n1 FAMC @F1@\n1 FAMS @F3@",
            "0 @I2@ INDI\n1 NAME Beth /Jones/\n1 SEX F\n1 DEAT Y\n1 FAMC @F2@\n1 FAMS @F3@",
            "0 @I3@ INDI\n1 NAME Carol /Smith/\n1 SEX F\n1 DEAT Y\n1 FAMS @F1@",
            "0 @I4@ INDI\n1 NAME David /Jones/\n1 SEX M\n1 DEAT Y\n1 FAMS @F2@",
            "0 @I5@ INDI\n1 NAME Evan /Smith/\n1 SEX M\n1 DEAT Y\n1 FAMC @F3@",
            "0 @I6@ INDI\n1 RESN privacy\n1 FAMC @F3@",
            "0 @F1@ FAM\n1 WIFE @I3@\n1 CHIL @I1@",
            "0 @F2@ FAM\n1 HUSB @I4@\n1 CHIL @I2@",
            "0 @F3@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 CHIL @I5@",
        ];

        foreach ($records as $record) {
            $import_service->importRecord($record, $tree, true);
        }

        $controller = new TomSelectRelatives(new RelationshipService(), new Validate());
        $individual = Registry::individualFactory()->make('I1', $tree);
        self::assertNotNull($individual);
        $response   = $controller->get($tree, $individual, '');
        $data       = json_decode((string) $response->getBody(), true)['data'];

        self::assertSame(['I3', 'I2', 'I5', 'I4'], array_column($data, 'value'));
        self::assertSame('mother', $data[0]['relationship']);
        self::assertStringNotContainsString('mother', $data[0]['text']);
        self::assertStringNotContainsString('mother', $data[0]['wtHtml']);

        $family = Registry::familyFactory()->make('F3', $tree);
        self::assertNotNull($family);
        $response = $controller->get($tree, $family, '@');
        $data     = json_decode((string) $response->getBody(), true)['data'];

        self::assertSame(['@I3@', '@I5@', '@I4@'], array_column($data, 'value'));
        self::assertStringContainsString('Arthur', $data[0]['relationship']);
        self::assertStringContainsString('Beth', $data[2]['relationship']);
    }
}
