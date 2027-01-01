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

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\ManageMedia;
use Fisharebest\Webtrees\Http\Controllers\ManageMediaData;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;

use function json_decode;
use function route;
use function substr_count;

use const JSON_THROW_ON_ERROR;

#[CoversClass(ManageMedia::class)]
#[CoversClass(ManageMediaData::class)]
class ManageMediaDataTest extends TestCase
{
    private MediaFileService&Stub $media_file_service;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        $this->media_file_service = self::createStub(MediaFileService::class);
        $this->media_file_service->method('allMediaFolders')->willReturn(new Collection(['media/']));
    }

    public function testDataLocal(): void
    {
        $datatables_service    = new DatatablesService();
        $gedcom_import_service = new GedcomImportService();
        $linked_record_service = new LinkedRecordService();
        $tree_service          = new TreeService($gedcom_import_service);
        $controller            = new ManageMediaData($datatables_service, $linked_record_service, $this->media_file_service, $tree_service);
        $response              = $controller->post('local', 'media/', 'include', length: 10);

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
    }

    public function testDataExternal(): void
    {
        $datatables_service    = new DatatablesService();
        $gedcom_import_service = new GedcomImportService();
        $linked_record_service = new LinkedRecordService();
        $tree_service          = new TreeService($gedcom_import_service);
        $controller            = new ManageMediaData($datatables_service, $linked_record_service, $this->media_file_service, $tree_service);
        $response              = $controller->post('external', 'media/', 'include', length: 10);

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
    }

    public function testDataUnused(): void
    {
        $datatables_service    = new DatatablesService();
        $gedcom_import_service = new GedcomImportService();
        $linked_record_service = new LinkedRecordService();
        $this->media_file_service->method('allFilesOnDisk')->willReturn(new Collection(['media/one.jpg', 'media/shared/two.jpg']));
        $this->media_file_service->method('allFilesInDatabase')->willReturn(new Collection());
        $tree_service = new TreeService($gedcom_import_service);
        $tree_service->create('name', 'title');
        $other = $tree_service->create('other', 'Smith & Jones');
        DB::query(table: 'gedcom')->whereEqual('gedcom_id', $other->id())->update(['media_folder' => 'media/shared/']);

        $controller   = new ManageMediaData($datatables_service, $linked_record_service, $this->media_file_service, $tree_service);
        $response     = $controller->post('unused', 'media/', 'include', length: 10);

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        $rows = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)['data'];

        self::assertStringContainsString('data-wt-confirm', $rows[0][0]);
        self::assertStringNotContainsString('dropdown-toggle', $rows[0][2]);
        self::assertSame(1, substr_count($rows[0][2], 'data-wt-create-media-url'));
        self::assertStringContainsString('data-wt-create-media-file="one.jpg"', $rows[0][2]);
        self::assertStringContainsString('data-wt-tree-title="title"', $rows[0][2]);

        self::assertStringContainsString('data-bs-toggle="dropdown"', $rows[1][2]);
        self::assertSame(2, substr_count($rows[1][2], 'data-wt-create-media-url'));
        self::assertStringContainsString('data-wt-create-media-file="shared/two.jpg"', $rows[1][2]);
        self::assertStringContainsString('data-wt-create-media-file="two.jpg"', $rows[1][2]);
        self::assertStringContainsString('data-wt-tree-title="Smith &amp; Jones"', $rows[1][2]);
    }

    public function testFilterDefaultsAndRedirect(): void
    {
        $controller = new ManageMedia($this->media_file_service, new Validate());
        $html       = (string) $controller->get()->getBody();

        self::assertStringContainsString('name="files" value="local" checked', $html);
        self::assertStringContainsString('name="media_folder" value="media/"', $html);
        self::assertMatchesRegularExpression('/name="subfolders" value="exclude"\s+checked/', $html);

        $response = $controller->post('unused', 'media/', 'include');
        self::assertSame(route(ManageMedia::class, [
            'files' => 'unused', 'media_folder' => 'media/', 'subfolders' => 'include',
        ]), $response->getHeaderLine('Location'));
    }

    #[TestWith(['local', 'missing/', 'include'])]
    #[TestWith(['unknown', 'media/', 'include'])]
    #[TestWith(['external', 'media/', 'unknown'])]
    public function testInvalidFilters(string $files, string $media_folder, string $subfolders): void
    {
        $controller = new ManageMedia($this->media_file_service, new Validate());

        $this->expectException(HttpBadRequestException::class);
        $controller->post($files, $media_folder, $subfolders);
    }

    public function testUnknownFolderDoesNotUseDefault(): void
    {
        $controller = new ManageMedia($this->media_file_service, new Validate());

        $this->expectException(HttpBadRequestException::class);
        $controller->get(media_folder: 'missing/');
    }
}
