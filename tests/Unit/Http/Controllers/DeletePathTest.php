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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Contracts\FilesystemFactoryInterface;
use Fisharebest\Webtrees\Http\Controllers\DeletePath;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(DeletePath::class)]
class DeletePathTest extends TestCase
{
    private function delete(string $path, FilesystemOperator $storage): void
    {
        $tree = self::createStub(Tree::class);
        $tree->method('mediaFolder')->willReturn('media/photos/');
        $trees = self::createStub(TreeService::class);
        $trees->method('all')->willReturn(new Collection([$tree]));
        Registry::container()->set(TreeService::class, $trees);
        $factory = self::createStub(FilesystemFactoryInterface::class);
        $factory->method('data')->willReturn($storage);
        $request = self::createRequest('POST', query: ['path' => $path, 'dbname' => 'other'], attributes: ['dbtype' => 'sqlite', 'dbname' => 'family'])
            ->withAttribute('route', new Route('/', DeletePath::class));
        $original = Registry::filesystem();
        Registry::filesystem($factory);
        try {
            Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
        } finally {
            Registry::filesystem($original);
        }
    }

    public function testIndividualMediaFileCanBeDeleted(): void
    {
        $storage = $this->createMock(FilesystemOperator::class);
        $storage->expects(self::once())->method('delete')->with('media/photos/unused.jpg');
        $this->delete('media/photos/unused.jpg', $storage);
    }

    #[TestWith(['./'])]
    #[TestWith(['.gitignore'])]
    #[TestWith(['./config.ini.php'])]
    #[TestWith(['family.sqlite'])]
    #[TestWith(['media/'])]
    #[TestWith(['media/photos/'])]
    public function testProtectedPathsAreNotDeleted(string $path): void
    {
        $storage = $this->createMock(FilesystemOperator::class);
        $storage->expects(self::never())->method('delete');
        $storage->expects(self::never())->method('deleteDirectory');
        $this->delete($path, $storage);
    }
}
