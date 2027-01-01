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
use Fisharebest\Webtrees\Http\Controllers\ExportGedcomClient;
use Fisharebest\Webtrees\Http\Controllers\ImportGedcom;
use Fisharebest\Webtrees\Http\Controllers\ManageTrees;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FilesystemOperator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function route;

#[CoversClass(ExportGedcomClient::class)]
#[CoversClass(ImportGedcom::class)]
class GedcomTransferTest extends TestCase
{
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        $this->tree = Registry::container()->get(TreeService::class)->create('test', 'Test');
    }

    public function testClientImportStagesFileAndSavesPreferences(): void
    {
        $factory = new Psr17Factory();
        $stream  = $factory->createStream("0 HEAD\n1 SOUR webtrees\n1 CHAR UTF-8\n0 TRLR\n");
        $file    = $factory->createUploadedFile($stream, null, 0, 'folder/upload.ged');
        $request = self::createRequest('POST', params: [
            'source'            => 'client',
            'encoding'          => '',
            'gedcom_media_path' => 'photos/',
            'keep_media'        => '1',
        ], files: ['client_file' => $file], attributes: ['tree' => $this->tree])
            ->withAttribute('route', new Route('/', ImportGedcom::class));

        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame(route(ManageTrees::class, ['tree' => $this->tree]), $response->getHeaderLine('Location'));
        self::assertSame('upload.ged', DB::query(table: 'gedcom')->whereEqual('gedcom_id', $this->tree->id())->value('gedcom_filename'));
        self::assertGreaterThan(0, DB::query(table: 'gedcom_chunk')->whereEqual('gedcom_id', $this->tree->id())->count());
        self::assertSame('photos/', $this->tree->getPreference('GEDCOM_MEDIA_PATH'));
        self::assertSame('1', $this->tree->getPreference('keep_media'));
    }

    public function testDownloadUsesSubmittedFilenameAndLineEndings(): void
    {
        $request = self::createRequest('POST', params: [
            'filename'     => 'family',
            'format'       => 'gedcom',
            'privacy'      => 'visitor',
            'encoding'     => 'UTF-8',
            'line_endings' => 'CRLF',
        ], attributes: ['tree' => $this->tree])->withAttribute('route', new Route('/', ExportGedcomClient::class));

        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame('attachment; filename="family.ged"', $response->getHeaderLine('Content-Disposition'));
        self::assertStringContainsString("0 HEAD\r\n", (string) $response->getBody());
    }

    #[TestWith(['unknown', 'visitor', 'UTF-8', 'LF'])]
    #[TestWith(['gedcom', 'unknown', 'UTF-8', 'LF'])]
    #[TestWith(['gedcom', 'visitor', 'unknown', 'LF'])]
    #[TestWith(['gedcom', 'visitor', 'UTF-8', 'unknown'])]
    public function testInvalidDownloadOptions(string $format, string $privacy, string $encoding, string $line_endings): void
    {
        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(ExportGedcomClient::class)->post($this->tree, 'family', $format, $privacy, $encoding, $line_endings);
    }

    #[TestWith(['client'])]
    #[TestWith(['server'])]
    public function testMissingFilePreservesPreferences(string $source): void
    {
        $this->tree->setPreference('keep_media', '1');
        $this->tree->setPreference('GEDCOM_MEDIA_PATH', 'original/');
        $response = Registry::container()->get(ImportGedcom::class)->post(self::createRequest('POST'), $this->tree, $source, '', 'new/');

        self::assertSame(route(ImportGedcom::class, ['tree' => $this->tree]), $response->getHeaderLine('Location'));
        self::assertSame('original/', $this->tree->getPreference('GEDCOM_MEDIA_PATH'));
        self::assertSame('1', $this->tree->getPreference('keep_media'));
    }

    public function testServerFileMustBeOfferedByTheForm(): void
    {
        $storage = $this->createMock(FilesystemOperator::class);
        $storage->method('listContents')->willReturn(new DirectoryListing([]));
        $storage->expects(self::never())->method('readStream');
        $factory = self::createStub(FilesystemFactoryInterface::class);
        $factory->method('data')->willReturn($storage);
        $original = Registry::filesystem();
        Registry::filesystem($factory);

        $this->expectException(HttpBadRequestException::class);
        try {
            Registry::container()->get(ImportGedcom::class)->post(self::createRequest('POST'), $this->tree, 'server', '', '', false, 'missing.ged');
        } finally {
            Registry::filesystem($original);
        }
    }
}
