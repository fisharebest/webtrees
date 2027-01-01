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

use Fisharebest\Webtrees\Contracts\FilesystemFactoryInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\MapDataImport;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(MapDataImport::class)]
class MapDataImportTest extends TestCase
{
    public function testClientFileImportsCoordinates(): void
    {
        self::createDatabase();
        $factory = new Psr17Factory();
        $file    = $factory->createUploadedFile($factory->createStream('0;Country;W2;N1;;'));
        $request = self::createRequest('POST', params: ['source' => 'client', 'options' => 'add'], files: ['client_file' => $file])
            ->withAttribute('route', new Route('/', MapDataImport::class));

        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        $location = DB::query(table: 'place_location')->whereEqual('place', 'Country');
        self::assertSame(1.0, (float) $location->value('latitude'));
        self::assertSame(-2.0, (float) $location->value('longitude'));
    }

    #[TestWith(['other', 'add'])]
    #[TestWith(['client', 'other'])]
    public function testRejectsInvalidOptions(string $source, string $options): void
    {
        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(MapDataImport::class)->post(self::createRequest('POST'), $source, $options);
    }

    public function testServerFileMustBeOfferedByTheForm(): void
    {
        $storage = $this->createMock(FilesystemOperator::class);
        $storage->method('listContents')->willReturn(new DirectoryListing([new FileAttributes('places/country.csv')]));
        $storage->expects(self::never())->method('readStream');
        $factory = self::createStub(FilesystemFactoryInterface::class);
        $factory->method('data')->willReturn($storage);
        $original = Registry::filesystem();
        Registry::filesystem($factory);

        $this->expectException(HttpBadRequestException::class);
        try {
            Registry::container()->get(MapDataImport::class)->post(self::createRequest('POST'), 'server', 'update', 'missing.csv');
        } finally {
            Registry::filesystem($original);
        }
    }
}
