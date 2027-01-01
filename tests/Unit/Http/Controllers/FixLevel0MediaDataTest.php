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
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\FixLevel0Media;
use Fisharebest\Webtrees\Http\Controllers\FixLevel0MediaData;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

use function json_decode;

use const JSON_THROW_ON_ERROR;

#[CoversClass(FixLevel0Media::class)]
#[CoversClass(FixLevel0MediaData::class)]
class FixLevel0MediaDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testFixLevel0MediaData(): void
    {
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('family', 'Family');
        $import->importRecord("0 @M1@ OBJE\n1 FILE first.jpg\n2 TITL Jane", $tree, true);
        $import->importRecord("0 @M2@ OBJE\n1 FILE second.jpg\n2 TITL John", $tree, true);
        $import->importRecord("0 @I1@ INDI\n1 DEAT Y\n1 OBJE @M1@\n1 OBJE @M2@", $tree, true);

        $request = self::createRequest(HttpRequestMethod::POST->value, ['draw' => '1'])->withParsedBody([
            'draw'   => '7',
            'start'  => '0',
            'length' => '10',
            'search' => ['value' => 'Jane', 'regex' => 'false'],
            'order'  => [['column' => '0', 'dir' => 'asc', 'name' => '']],
        ])->withAttribute('route', new Route('/', FixLevel0MediaData::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(7, $data['draw']);
        self::assertSame(2, $data['recordsTotal']);
        self::assertSame(1, $data['recordsFiltered']);
        self::assertStringContainsString('Jane', $data['data'][0][2]);
        self::assertStringContainsString('data-confirm="', $data['data'][0][4]);
        self::assertStringContainsString('data-tree-name="family"', $data['data'][0][4]);
    }

    public function testMovesOnlySelectedMediaToFact(): void
    {
        $user = Registry::container()->get(UserService::class)->create('editor', 'Editor', 'editor@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);

        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('family', 'Family');
        $import->importRecord("0 @M1@ OBJE\n1 FILE first.jpg", $tree, true);
        $import->importRecord("0 @M2@ OBJE\n1 FILE second.jpg", $tree, true);
        $import->importRecord("0 @I1@ INDI\n1 DEAT Y\n1 OBJE @M1@\n1 OBJE @M2@", $tree, true);
        $individual = Registry::individualFactory()->make('I1', $tree);
        $request    = self::createRequest('POST', params: [
            'tree'       => $tree->name(),
            'individual' => 'I1',
            'media'      => 'M1',
            'fact_id'    => $individual->facts(['DEAT'])->first()->id(),
        ])->withAttribute('route', new Route('/', FixLevel0Media::class));

        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame(HttpStatusCode::NoContent->value, $response->getStatusCode());
        self::assertSame("0 @I1@ INDI\n1 DEAT Y\n2 OBJE @M1@\n1 OBJE @M2@", DB::query()->from('individuals')->whereEqual('i_id', 'I1')->value('i_gedcom'));
    }
}
