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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\AbstractMediaUpload;
use Fisharebest\Webtrees\Http\Controllers\CreateMediaObject;
use Fisharebest\Webtrees\Http\Controllers\UploadMedia;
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
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(AbstractMediaUpload::class)]
#[CoversClass(CreateMediaObject::class)]
#[CoversClass(UploadMedia::class)]
class MediaUploadTest extends TestCase
{
    /** @param array<string,string> $fields */
    private function createMedia(array $fields): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('test', 'Test');
        Auth::login((new UserService(new SystemClock()))->create('editor', 'Editor', 'editor@example.com', 'test'));
        $request = self::createRequest('POST', params: $fields + [
            'note'        => 'Family album',
            'title'       => 'Photo',
            'type'        => '',
            'restriction' => '',
        ], attributes: ['tree' => $tree])->withAttribute('route', new Route('/', CreateMediaObject::class));

        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    /** @param array<string,string> $fields */
    #[TestWith([['file_location' => 'unknown']])]
    #[TestWith([['file_location' => 'url']])]
    #[TestWith([['file_location' => 'unused']])]
    #[TestWith([['file_location' => 'upload', 'folder' => '', 'new_file' => '', 'auto' => 'yes']])]
    #[TestWith([['file_location' => 'url', 'remote' => 'https://example.com/photo.jpg', 'restriction' => 'unknown']])]
    public function testInvalidMediaFieldsAreRejected(array $fields): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->createMedia($fields);
    }

    public function testRemoteFileDoesNotRequireUploadFields(): void
    {
        $this->createMedia(['file_location' => 'url', 'remote' => 'https://example.com/photo.jpg', 'restriction' => 'PRIVACY']);

        $gedcom = DB::query()->from('media')->value('m_gedcom');
        self::assertStringContainsString('1 FILE https://example.com/photo.jpg', $gedcom);
        self::assertStringContainsString('1 NOTE Family album', $gedcom);
        self::assertStringContainsString('1 RESN PRIVACY', $gedcom);
    }

    public function testUploadRequiresMatchingFolderAndFilenameKeys(): void
    {
        $request = self::createRequest('POST')->withUploadedFiles(['files' => [2 => self::createStub(UploadedFileInterface::class)]]);

        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(UploadMedia::class)->post($request, [2 => 'media/'], [1 => 'photo.jpg']);
    }
}
