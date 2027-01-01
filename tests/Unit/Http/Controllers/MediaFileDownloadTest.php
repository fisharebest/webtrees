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

use Fisharebest\Webtrees\Contracts\ImageFactoryInterface;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\MediaFileDownload;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

#[CoversClass(MediaFileDownload::class)]
class MediaFileDownloadTest extends TestCase
{
    #[TestWith(['inline', ''])]
    #[TestWith(['attachment', 'attachment; filename="photo.jpg"'])]
    public function testDownloadDisposition(string $disposition, string $header): void
    {
        self::createDatabase();
        Registry::container()->set(UserInterface::class, new GuestUser());
        $tree  = Registry::container()->get(TreeService::class)->create('test', 'Test');
        $media = Registry::mediaFactory()->make('M1', $tree, "0 @M1@ OBJE\n1 FILE folder/photo.jpg");
        self::assertNotNull($media);
        $file = $media->firstImageFile();
        self::assertNotNull($file);
        parse_str((string) parse_url($file->downloadUrl($disposition), PHP_URL_QUERY), $query);

        $request = self::createRequest(query: $query, attributes: ['tree' => $tree])
            ->withAttribute('route', new Route('/', MediaFileDownload::class));
        $images = self::createStub(ImageFactoryInterface::class);
        $images->method('mediaFileContents')->willReturn('image bytes');
        $original = Registry::imageFactory();
        Registry::imageFactory($images);
        try {
            $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
        } finally {
            Registry::imageFactory($original);
        }

        self::assertSame($header, $response->getHeaderLine('Content-Disposition'));
        self::assertSame('image/jpeg', $response->getHeaderLine('Content-Type'));
        self::assertSame('image bytes', (string) $response->getBody());
    }

    public function testInvalidDispositionIsRejected(): void
    {
        self::createDatabase();
        Registry::container()->set(UserInterface::class, new GuestUser());
        $tree  = Registry::container()->get(TreeService::class)->create('test', 'Test');
        $media = Registry::mediaFactory()->make('M1', $tree, "0 @M1@ OBJE\n1 FILE photo.jpg");
        self::assertNotNull($media);

        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(MediaFileDownload::class)->get($tree, $media, 'file', 'other');
    }
}
