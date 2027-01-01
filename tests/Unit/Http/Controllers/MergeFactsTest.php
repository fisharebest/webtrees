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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Http\Controllers\MergeFacts;
use Fisharebest\Webtrees\Http\Controllers\MergeRecords;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function array_map;
use function route;

#[CoversClass(MergeFacts::class)]
#[CoversClass(MergeRecords::class)]
class MergeFactsTest extends TestCase
{
    public function testIdenticalRecordsReturnToSelection(): void
    {
        self::createDatabase();
        $tree   = Registry::container()->get(TreeService::class)->create('name', 'title');
        $record = Registry::individualFactory()->make('X1', $tree);
        self::assertNotNull($record);

        $response = (new MergeRecords())->post($tree, $record, clone $record);

        self::assertSame(route(MergeRecords::class, ['tree' => $tree, 'xref1' => 'X1', 'xref2' => 'X1']), $response->getHeaderLine('Location'));
    }

    /** @param array<mixed> $keep */
    #[TestWith([['unknown']])]
    #[TestWith([[['nested']]])]
    public function testInvalidSelectionDoesNotMergeRecords(array $keep): void
    {
        self::createDatabase();
        $tree   = Registry::container()->get(TreeService::class)->create('name', 'title');
        $first  = Registry::individualFactory()->make('I1', $tree, "0 @I1@ INDI\n1 NAME First");
        $second = Registry::individualFactory()->make('I2', $tree, "0 @I2@ INDI\n1 NAME Second");
        self::assertNotNull($first);
        self::assertNotNull($second);
        Registry::container()->set(UserInterface::class, Auth::user());

        $this->expectException(HttpBadRequestException::class);
        try {
            Registry::container()->get(MergeFacts::class)->post($tree, $first, $second, [], $keep);
        } finally {
            self::assertSame(0, DB::query()->from('change')->whereEqual('gedcom_id', $tree->id())->count());
        }
    }

    public function testMergeKeepsSharedAndSelectedFactsOnly(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('name', 'title');
        $user   = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);
        Registry::container()->set(UserInterface::class, $user);

        $import->importRecord("0 @I1@ INDI\n1 NAME Jane /Doe/\n1 OCCU Farmer", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 NAME Jane /Doe/\n1 OCCU Teacher", $tree, true);
        $first  = Registry::individualFactory()->make('I1', $tree);
        $second = Registry::individualFactory()->make('I2', $tree);
        self::assertNotNull($first);
        self::assertNotNull($second);
        $name       = $first->facts(['NAME'])->first();
        $occupation = $second->facts(['OCCU'])->first();
        self::assertNotNull($name);
        self::assertNotNull($occupation);

        Registry::container()->get(MergeFacts::class)->post($tree, $first, $second, [$name->id()], [$occupation->id()]);

        $gedcom = DB::query(table: 'change')->whereEqual('gedcom_id', $tree->id())->whereEqual('xref', 'I1')->value('new_gedcom');
        self::assertStringContainsString("1 NAME Jane /Doe/\n1 OCCU Teacher", $gedcom);
        self::assertStringNotContainsString('Farmer', $gedcom);
    }

    public function testMergesHitCountersByPageName(): void
    {
        self::createDatabase();

        $import_service = new GedcomImportService();
        $tree           = (new TreeService($import_service))->create('name', 'title');
        $user           = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $import_service->importRecord('0 @N1@ NOTE First', $tree, true);
        $import_service->importRecord('0 @N2@ NOTE Second', $tree, true);

        DB::query(table: 'hit_counter')->insertBatch([
            ['gedcom_id' => $tree->id(), 'page_name' => 'note', 'page_parameter' => 'N1', 'page_count' => 3],
            ['gedcom_id' => $tree->id(), 'page_name' => 'note', 'page_parameter' => 'N2', 'page_count' => 4],
            ['gedcom_id' => $tree->id(), 'page_name' => 'record', 'page_parameter' => 'N2', 'page_count' => 5],
            ['gedcom_id' => $tree->id(), 'page_name' => 'note', 'page_parameter' => 'X1', 'page_count' => 9],
        ]);

        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'xref1' => 'N1',
            'xref2' => 'N2',
            'keep1' => [],
            'keep2' => [],
        ], attributes: ['tree' => $tree])->withAttribute('route', new Route('/', MergeFacts::class));

        Registry::container()->set(UserInterface::class, $user);
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        $rows = DB::query()
            ->select('page_name', 'page_parameter', 'page_count')
            ->from('hit_counter')
            ->whereEqual('gedcom_id', $tree->id())
            ->orderBy(
                DB::ascending('page_name'),
                DB::ascending('page_parameter'),
            )
            ->get();
        $hits = array_map(static fn (object $row): array => [$row->page_name, $row->page_parameter, $row->page_count], $rows);

        self::assertSame([
            ['note', 'N1', 7],
            ['note', 'X1', 9],
            ['record', 'N1', 5],
        ], $hits);
    }
}
