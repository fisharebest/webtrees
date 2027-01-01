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
use Fisharebest\Database\Driver;
use Fisharebest\Webtrees\Contracts\FilesystemFactoryInterface;
use Fisharebest\Webtrees\Http\Controllers\CleanDataFolder;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CleanDataFolder::class)]
class CleanDataFolderTest extends TestCase
{
    public function testOnlyUnusedEntriesHaveDeleteLinks(): void
    {
        self::createDatabase();
        $tree = self::createStub(Tree::class);
        $tree->method('mediaFolder')->willReturn('media/photos/');
        $trees = self::createStub(TreeService::class);
        $trees->method('all')->willReturn(new Collection([$tree]));
        Registry::container()->set(TreeService::class, $trees);
        $storage = self::createStub(FilesystemOperator::class);
        $storage->method('listContents')->willReturn(new DirectoryListing([
            new DirectoryAttributes('media'),
            new FileAttributes('family.sqlite'),
            new FileAttributes('backup.ged'),
        ]));
        $factory = self::createStub(FilesystemFactoryInterface::class);
        $factory->method('data')->willReturn($storage);
        $original = Registry::filesystem();
        Registry::filesystem($factory);
        try {
            $response = Registry::container()->get(CleanDataFolder::class)->get('family', Driver::SQLite);
        } finally {
            Registry::filesystem($original);
        }

        $html = (string) $response->getBody();
        self::assertStringContainsString('path=backup.ged', $html);
        self::assertStringNotContainsString('path=family.sqlite', $html);
        self::assertStringNotContainsString('path=media', $html);
    }
}
