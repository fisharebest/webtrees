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

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Factories\MediaFactory;
use Fisharebest\Webtrees\Http\Controllers\RedirectMediaViewerPhp;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpGoneException;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RedirectMediaViewerPhp::class)]
class RedirectMediaViewerPhpTest extends AbstractRecordRedirectTestCase
{
    public function testRedirectUsingDefaultTree(): void
    {
        Site::setPreference('DEFAULT_GEDCOM', 'tree1');

        $tree = self::createStub(Tree::class);
        $tree
            ->method('name')
            ->willReturn('tree1');

        $tree_service = $this->createMock(TreeService::class);
        $tree_service
            ->expects($this->once())
            ->method('all')
            ->willReturn(new Collection(['tree1' => $tree]));

        $media = self::createStub(Media::class);
        $media
            ->method('url')
            ->willReturn('https://www.example.com');

        $media_factory = $this->createMock(MediaFactory::class);
        $media_factory
            ->expects($this->once())
            ->method('make')
            ->with('X123', $tree)
            ->willReturn($media);

        Registry::mediaFactory($media_factory);

        $response = $this->redirect(RedirectMediaViewerPhp::class, $tree_service, ['mid' => 'X123']);

        self::assertSame(HttpStatusCode::MovedPermanently->value, $response->getStatusCode());
        self::assertSame('https://www.example.com', $response->getHeaderLine('Location'));
        self::assertSame('<https://www.example.com>; rel="canonical"', $response->getHeaderLine('Link'));
    }

    public function testNoSuchRecord(): void
    {
        $tree = self::createStub(Tree::class);

        $tree_service = $this->createMock(TreeService::class);
        $tree_service
            ->expects($this->once())
            ->method('all')
            ->willReturn(new Collection(['tree1' => $tree]));

        $this->expectException(HttpGoneException::class);

        $this->redirect(RedirectMediaViewerPhp::class, $tree_service, ['ged' => 'tree1', 'mid' => 'X123']);
    }

    public function testNoSuchTree(): void
    {
        $tree_service = $this->createMock(TreeService::class);
        $tree_service
            ->expects($this->once())
            ->method('all')
            ->willReturn(new Collection([]));

        $this->expectException(HttpGoneException::class);

        $this->redirect(RedirectMediaViewerPhp::class, $tree_service, ['ged' => 'tree1', 'mid' => 'X123']);
    }

    public function testMissingTreeWithoutDefault(): void
    {
        $tree_service = self::createStub(TreeService::class);
        $tree_service->method('all')->willReturn(new Collection([]));

        $this->expectException(HttpGoneException::class);

        $this->redirect(RedirectMediaViewerPhp::class, $tree_service, ['mid' => 'X123']);
    }

    public function testMissingXrefParameter(): void
    {
        $tree_service = self::createStub(TreeService::class);

        $this->expectException(HttpBadRequestException::class);

        $this->redirect(RedirectMediaViewerPhp::class, $tree_service, ['ged' => 'tree1']);
    }
}
