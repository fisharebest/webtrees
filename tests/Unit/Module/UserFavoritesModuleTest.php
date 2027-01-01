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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Module\UserFavoritesModule;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function array_column;
use function substr_count;

#[CoversClass(UserFavoritesModule::class)]
class UserFavoritesModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(UserFavoritesModule::class));
    }

    public function testDeleteOnlyRemovesPersonalFavoritesInCurrentTree(): void
    {
        self::createDatabase();
        $user = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        Auth::login($user);
        $trees      = new TreeService(new GedcomImportService());
        $tree       = $trees->create('test', 'Test');
        $other_tree = $trees->create('other', 'Other');
        $module     = new UserFavoritesModule();
        $request    = self::createRequest('POST', params: [
            'type'  => 'url',
            'url'   => 'https://example.org/',
            'title' => '',
            'note'  => '',
        ], attributes: ['tree' => $tree])->withAttribute('user', $user);
        $module->postAddFavoriteAction($request);
        $favorite = $module->getFavorites($tree, $user)[0];
        $request  = $request->withQueryParams(['favorite_id' => $favorite->favorite_id]);

        $module->postDeleteFavoriteAction($request->withAttribute('tree', $other_tree));
        self::assertCount(1, $module->getFavorites($tree, $user));

        $module->postDeleteFavoriteAction($request);
        self::assertSame([], $module->getFavorites($tree, $user));
    }

    public function testEditOnlyUpdatesOwnUrlFavoriteInCurrentTree(): void
    {
        self::createDatabase();

        $users = new UserService(new SystemClock());
        $user  = $users->create('first', 'First', 'first@example.com', 'secret');
        $other = $users->create('second', 'Second', 'second@example.com', 'secret');
        Auth::login($user);

        $trees      = new TreeService(new GedcomImportService());
        $tree       = $trees->create('first', 'First');
        $other_tree = $trees->create('second', 'Second');
        $module     = new UserFavoritesModule();
        $module->setName('favorites');

        $rows = [
            [$tree, $user, 'New note'],
            [$tree, $other, 'Old note'],
            [$other_tree, $user, 'Old note'],
        ];

        foreach ($rows as [$owner_tree, $owner, $expected_note]) {
            $id = DB::query(table: 'favorite')->insertGetId([
                'gedcom_id'     => $owner_tree->id(),
                'user_id'       => $owner->id(),
                'favorite_type' => 'URL',
                'url'           => 'https://example.com/',
                'title'         => 'A & B',
                'note'          => 'Old note',
            ], 'favorite_id');

            $request = self::createRequest(
                query: ['favorite_id' => (string) $id],
                params: ['url' => 'https://example.org/', 'title' => '', 'note' => 'New note'],
                attributes: ['tree' => $tree],
            )->withAttribute('user', $user);

            if ($owner === $user && $owner_tree === $tree) {
                $html = $module->getBlock($tree, 42, $module::CONTEXT_EMBED);
                self::assertStringContainsString('data-bs-target="#edit-favorite-42-' . $id . '"', $html);
                self::assertStringContainsString('<span class="visually-hidden">Edit</span>', $html);
                self::assertStringContainsString('<span class="visually-hidden">Remove</span>', $html);
                self::assertStringContainsString('value="A &amp; B"', $html);
                self::assertStringContainsString('>Old note</textarea>', $html);
            }

            $module->postEditFavoriteAction($request);
            self::assertSame($expected_note, DB::query(table: 'favorite')->whereEqual('favorite_id', $id)->value('note'));
        }

        $favorite = $module->getFavorites($tree, $user)[0];
        self::assertSame('https://example.org/', $favorite->url);
        self::assertSame($favorite->url, $favorite->title);
    }

    public function testGetsOnlyFavoritesForTheGivenUserAndTree(): void
    {
        self::createDatabase();

        $user_service = new UserService(new SystemClock());
        $user         = $user_service->create('first', 'First', 'first@example.com', 'secret');
        $other_user   = $user_service->create('second', 'Second', 'second@example.com', 'secret');
        $tree_service = new TreeService(new GedcomImportService());
        $tree         = $tree_service->create('first', 'First');
        $other_tree   = $tree_service->create('second', 'Second');

        $rows = [
            [$tree->id(), $user->id(), 'Selected'],
            [$tree->id(), $other_user->id(), 'Other user'],
            [$other_tree->id(), $user->id(), 'Other tree'],
        ];

        foreach ($rows as [$tree_id, $user_id, $title]) {
            DB::query(table: 'favorite')->insert([
                'gedcom_id'     => $tree_id,
                'user_id'       => $user_id,
                'favorite_type' => 'URL',
                'url'           => 'https://example.com/',
                'title'         => $title,
            ]);
        }

        $favorites = (new UserFavoritesModule())->getFavorites($tree, $user);

        self::assertCount(1, $favorites);
        self::assertSame('Selected', $favorites[0]->title);
        self::assertNull($favorites[0]->record);
    }

    public function testMoveSkipsOtherUsersAndTreesAndStopsAtListEnds(): void
    {
        self::createDatabase();

        $users      = new UserService(new SystemClock());
        $user       = $users->create('first', 'First', 'first@example.com', 'secret');
        $other_user = $users->create('second', 'Second', 'second@example.com', 'secret');
        $trees      = new TreeService(new GedcomImportService());
        $tree       = $trees->create('first', 'First');
        $other_tree = $trees->create('second', 'Second');
        Auth::login($user);

        $module = new UserFavoritesModule();
        $module->setName('favorites');
        $rows = [
            [$tree, $user, 'A'],
            [$tree, $other_user, 'B'],
            [$other_tree, $user, 'C'],
            [$tree, $user, 'D'],
            [$tree, $user, 'E'],
        ];
        $ids = [];
        foreach ($rows as [$owner_tree, $owner, $title]) {
            $ids[$title] = DB::query(table: 'favorite')->insertGetId([
                'gedcom_id'     => $owner_tree->id(),
                'user_id'       => $owner->id(),
                'favorite_type' => 'URL',
                'url'           => 'https://example.com/' . $title,
                'title'         => $title,
            ], 'favorite_id');
        }

        $moves = [
            ['A', 'up', ['A', 'D', 'E']],
            ['E', 'down', ['A', 'D', 'E']],
            ['B', 'down', ['A', 'D', 'E']],
            ['A', 'down', ['D', 'A', 'E']],
            ['D', 'up', ['A', 'D', 'E']],
        ];
        foreach ($moves as [$position, $direction, $expected]) {
            $request = self::createRequest(
                query: ['favorite_id' => (string) $ids[$position]],
                params: ['direction' => $direction],
                attributes: ['tree' => $tree],
            )->withAttribute('user', $user);
            $module->postMoveFavoriteAction($request);
            self::assertSame($expected, array_column($module->getFavorites($tree, $user), 'title'));
        }

        $html = $module->getBlock($tree, 42, $module::CONTEXT_EMBED);
        self::assertSame(2, substr_count($html, 'name="direction" value="up"'));
        self::assertSame(2, substr_count($html, 'name="direction" value="down"'));
    }

    public function testRepeatedFavoriteSubmissionsCreateSeparateRows(): void
    {
        self::createDatabase();

        $user = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        Auth::login($user);
        $tree = (new TreeService(new GedcomImportService()))->create('test', 'Test');
        $module = new UserFavoritesModule();

        foreach (['url' => 'URL', 'indi' => 'INDI'] as $type => $favorite_type) {
            foreach (['first', 'second'] as $note) {
                $request = self::createRequest(
                    params: [
                        'note'      => $note,
                        'title'     => 'Link',
                        'url'       => 'https://example.com/',
                        'type'      => $type,
                        'indi-xref' => 'X1',
                    ],
                    attributes: ['tree' => $tree],
                )->withAttribute('user', $user);

                $module->postAddFavoriteAction($request);
            }

            self::assertSame(['first', 'second'], DB::query()
                ->from('favorite')
                ->whereEqual('gedcom_id', $tree->id())
                ->whereEqual('user_id', $user->id())
                ->whereEqual('favorite_type', $favorite_type)
                ->orderBy(DB::ascending('favorite_id'))
                ->pluck('note'));
        }
    }
}
