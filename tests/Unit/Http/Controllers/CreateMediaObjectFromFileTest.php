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
use Fisharebest\Webtrees\Http\Controllers\CreateMediaObjectFromFile;
use Fisharebest\Webtrees\Http\Controllers\ManageMedia;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\MediaFileService;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Services\PhpService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function e;
use function route;
use function urldecode;
use function view;

#[CoversClass(CreateMediaObjectFromFile::class)]
class CreateMediaObjectFromFileTest extends TestCase
{
    public function testFormDoesNotOverrideTheTreeInTheActionUrl(): void
    {
        $url  = route(ManageMedia::class, ['files' => 'unused', 'media_folder' => 'media/', 'subfolders' => 'include']);
        $form = view('modals/create-media-from-file', ['media_types' => [], 'url' => $url]);

        self::assertStringContainsString('name="file"', $form);
        self::assertStringNotContainsString('name="tree"', $form);
        self::assertStringContainsString('name="url" value="' . e($url) . '"', $form);
    }

    public function testSaveReturnsToTheListOrShowsTheNewRecord(): void
    {
        self::createDatabase();

        $import     = new GedcomImportService();
        $tree       = (new TreeService($import))->create('selected', 'Selected');
        $user       = (new UserService(new SystemClock()))->create('editor', 'Editor', 'editor@example.com', 'test');
        $controller = new CreateMediaObjectFromFile(new MediaFileService(new PhpService()), new PendingChangesService($import));
        $params     = ['file' => 'photo.jpg', 'title' => 'Photo', 'type' => '', 'note' => ''];
        $url        = route(ManageMedia::class, ['files' => 'unused', 'media_folder' => 'media/', 'subfolders' => 'include']);

        Auth::login($user);

        $response = $controller->post(self::createRequest('POST', [], $params + ['url' => $url]), $tree);
        self::assertSame($url, $response->getHeaderLine('Location'));

        $response = $controller->post(self::createRequest('POST', [], $params), $tree);
        self::assertStringContainsString('/selected/media/', urldecode($response->getHeaderLine('Location')));
    }
}
