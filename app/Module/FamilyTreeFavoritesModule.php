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

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Controllers\TreePage;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;
use function route;
use function view;

class FamilyTreeFavoritesModule extends AbstractModule implements ModuleBlockInterface
{
    use ModuleBlockTrait;
    use EditFavoriteTrait;

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Favorites');
    }

    public function description(): string
    {
        /* I18N: Description of the “Favorites” module */
        return I18N::translate('Display and manage a family tree’s favorite pages.');
    }

    /**
     * Generate the HTML content of this block.
     *
     * @param array<string,string> $config
     */
    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        $content = view('modules/favorites/favorites', [
            'block_id'    => $block_id,
            'can_edit'    => Auth::isManager($tree),
            'favorites'   => $this->getFavorites($tree),
            'module_name' => $this->name(),
            'tree'        => $tree,
        ]);

        if ($context !== self::CONTEXT_EMBED) {
            return view('modules/block-template', [
                'block'      => $this->blockCssClass(),
                'id'         => $block_id,
                'config_url' => '',
                'title'      => $this->title(),
                'content'    => $content,
            ]);
        }

        return $content;
    }

    /**
     * Should this block load asynchronously using AJAX?
     * Simple blocks are faster in-line, more complex ones can be loaded later.
     */
    public function loadAjax(): bool
    {
        return false;
    }

    /**
     * Can this block be shown on the user’s home page?
     */
    public function isUserBlock(): bool
    {
        return false;
    }

    /**
     * Can this block be shown on the tree’s home page?
     */
    public function isTreeBlock(): bool
    {
        return true;
    }

    /**
     * Get the favorites for a family tree
     *
     * @return array<int,object{
     *      favorite_id:string,
     *      favorite_type:string,
     *      url:string|null,
     *      note:string|null,
     *      title:string|null,
     *      record:GedcomRecord|null
     *  }>
     */
    public function getFavorites(Tree $tree): array
    {
        return DB::query()
            ->select('favorite_id', 'xref', 'favorite_type', 'url', 'title', 'note')
            ->from('favorite')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereNull('user_id')
            ->orderBy(DB::ascending('favorite_id'))
            ->get(in: Collection::class)
            ->map(static function (object $row) use ($tree): object {
                if ($row->xref !== null) {
                    $row->record = Registry::gedcomRecordFactory()->make($row->xref, $tree);

                    if ($row->record instanceof GedcomRecord && !$row->record->canShowName()) {
                        $row->record = null;
                        $row->note   = null;
                    }
                } else {
                    $row->record = null;
                }

                return $row;
            })
            ->array();
    }

    public function postAddFavoriteAction(ServerRequestInterface $request): ResponseInterface
    {
        $attributes = new RequestAttributes($request);
        $tree       = $attributes->tree();
        $user       = $attributes->user();

        if (Auth::isManager($tree, $user)) {
            $this->addFavorite($request, $tree, null);
        }

        $url = route(TreePage::class, ['tree' => $tree]);

        return redirect($url);
    }

    public function postDeleteFavoriteAction(ServerRequestInterface $request): ResponseInterface
    {
        $attributes = new RequestAttributes($request);
        $tree       = $attributes->tree();
        $user       = $attributes->user();

        if (Auth::isManager($tree, $user)) {
            DB::query(table: 'favorite')
                ->whereEqual('gedcom_id', $tree->id())
                ->whereEqual('favorite_id', $this->favoriteId($request))
                ->whereNull('user_id')
                ->delete();
        }

        $url = route(TreePage::class, ['tree' => $tree]);

        return redirect($url);
    }

    public function postEditFavoriteAction(ServerRequestInterface $request): ResponseInterface
    {
        $attributes = new RequestAttributes($request);
        $tree       = $attributes->tree();
        $user       = $attributes->user();

        if (Auth::isManager($tree, $user)) {
            $this->editFavorite($request, $tree, DB::query(table: 'favorite')->whereNull('user_id'));
        }

        return redirect(route(TreePage::class, ['tree' => $tree]));
    }

    public function postMoveFavoriteAction(ServerRequestInterface $request): ResponseInterface
    {
        $attributes = new RequestAttributes($request);
        $tree       = $attributes->tree();
        $user       = $attributes->user();

        if (Auth::isManager($tree, $user)) {
            $this->moveFavorite($request, $tree, DB::query(table: 'favorite')->whereNull('user_id'));
        }

        return redirect(route(TreePage::class, ['tree' => $tree]));
    }
}
