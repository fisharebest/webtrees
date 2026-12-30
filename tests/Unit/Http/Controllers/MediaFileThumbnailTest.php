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
use Fisharebest\Webtrees\Cache;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\CacheFactoryInterface;
use Fisharebest\Webtrees\Contracts\FilesystemFactoryInterface;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Controllers\MediaFileThumbnail;
use Fisharebest\Webtrees\MediaCrop;
use Fisharebest\Webtrees\MediaFile;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

use function dirname;
use function imagecreatefromstring;
use function imagesx;
use function imagesy;
use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

#[CoversClass(MediaFileThumbnail::class)]
class MediaFileThumbnailTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(MediaFileThumbnail::class));
    }

    public function testThumbnailShowsOnlyTheCroppedPart(): void
    {
        [$tree, $media_file, $user] = $this->photo();

        $crop  = new MediaCrop(top: 10, left: 20, height: 30, width: 50);
        $image = $this->thumbnail($tree, $user, $media_file->imageUrl(100, 100, 'contain', $crop));

        // 50 x 30 pixels, enlarged to fit 100 x 100.
        self::assertSame([100, 60], $image);
    }

    public function testThumbnailsWithAndWithoutCropAreCachedApart(): void
    {
        [$tree, $media_file, $user] = $this->photo();

        $crop    = new MediaCrop(top: 10, left: 20, height: 30, width: 50);
        $cropped = $this->thumbnail($tree, $user, $media_file->imageUrl(100, 100, 'contain', $crop));
        $whole   = $this->thumbnail($tree, $user, $media_file->imageUrl(100, 100, 'contain'));

        self::assertSame([100, 60], $cropped);
        // The whole portrait: taller than wide.
        self::assertLessThan($whole[1], $whole[0]);
    }

    /**
     * A tree with one photo, a file cache that keeps what it is given, and an administrator.
     *
     * @return array{0:Tree,1:MediaFile,2:UserInterface}
     */
    private function photo(): array
    {
        self::createDatabase();

        $cache_factory = self::createStub(CacheFactoryInterface::class);
        $cache_factory->method('array')->willReturn(new Cache(new ArrayAdapter()));
        $cache_factory->method('file')->willReturn(new Cache(new ArrayAdapter()));
        Registry::cache($cache_factory);

        $media_folder       = new Filesystem(new LocalFilesystemAdapter(dirname(__DIR__, 3) . '/data/media'));
        $filesystem_factory = self::createStub(FilesystemFactoryInterface::class);
        $filesystem_factory->method('data')->willReturn($media_folder);
        Registry::filesystem($filesystem_factory);

        $tree = (new TreeService(new GedcomImportService()))->create('tree', 'Tree');
        $user = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $media      = $tree->createMediaObject("0 @@ OBJE\n1 FILE Elizabeth_II.jpg\n2 FORM jpg\n3 TYPE photo");
        $media_file = $media->firstImageFile();
        self::assertInstanceOf(MediaFile::class, $media_file);

        return [$tree, $media_file, $user];
    }

    /**
     * The size of the thumbnail behind an image URL.
     *
     * @return array{0:int,1:int}
     */
    private function thumbnail(Tree $tree, UserInterface $user, string $url): array
    {
        /** @var array<string> $query */
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $request  = self::createRequest(query: $query, attributes: ['tree' => $tree]);
        $response = (new MediaFileThumbnail($user))->get($request, $tree);

        self::assertSame(200, $response->getStatusCode());

        $image = imagecreatefromstring((string) $response->getBody());
        self::assertNotFalse($image);

        return [imagesx($image), imagesy($image)];
    }
}
