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

use Fisharebest\Webtrees\Contracts\CacheFactoryInterface;
use Fisharebest\Webtrees\Contracts\ImageFactoryInterface;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\ImageOperation;
use Fisharebest\Webtrees\Exceptions\ImageException;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\MediaFileThumbnail;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

#[CoversClass(MediaFileThumbnail::class)]
class MediaFileThumbnailTest extends TestCase
{
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        Registry::container()->set(UserInterface::class, new GuestUser());
        $this->tree = Registry::container()->get(TreeService::class)->create('test', 'Test');
    }

    private function signedRequest(): ServerRequestInterface
    {
        $media = Registry::mediaFactory()->make('M1', $this->tree, "0 @M1@ OBJE\n1 FILE photo.jpg");
        self::assertNotNull($media);
        $file = $media->firstImageFile();
        self::assertNotNull($file);
        parse_str((string) parse_url($file->imageUrl(120, 80, 'crop'), PHP_URL_QUERY), $query);

        return self::createRequest(query: $query, attributes: ['tree' => $this->tree])
            ->withAttribute('route', new Route('/', MediaFileThumbnail::class));
    }

    public function testMissingMediaReturnsImageError(): void
    {
        $this->expectException(ImageException::class);
        $this->expectExceptionCode(404);
        Registry::container()->get(MediaFileThumbnail::class)->get(self::createRequest(), $this->tree, 'M2', 'file');
    }

    public function testSignedUrlRendersRequestedThumbnail(): void
    {
        $request = $this->signedRequest();
        $images  = $this->createMock(ImageFactoryInterface::class);
        $images->expects(self::once())->method('mediaFileThumbnail')
            ->with(self::anything(), 120, 80, ImageOperation::Crop, self::anything())
            ->willReturn('thumbnail');
        $original_images = Registry::imageFactory();
        $original_cache  = Registry::cache();
        $cache           = self::createStub(CacheFactoryInterface::class);
        $cache->method('array')->willReturn($original_cache->array());
        $cache->method('file')->willReturn($original_cache->array());
        Registry::cache($cache);
        Registry::imageFactory($images);
        try {
            $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
        } finally {
            Registry::imageFactory($original_images);
            Registry::cache($original_cache);
        }

        self::assertSame('thumbnail', (string) $response->getBody());
    }

    public function testUnsignedResizeIsRejected(): void
    {
        $request = $this->signedRequest()->withAttribute('w', '240');

        $this->expectException(ImageException::class);
        $this->expectExceptionCode(403);
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }
}
