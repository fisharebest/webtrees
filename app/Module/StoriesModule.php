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

use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\ControlPanel;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\HtmlService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function e;
use function explode;
use function in_array;
use function redirect;
use function route;
use function view;

class StoriesModule extends AbstractModule implements ModuleConfigInterface, ModuleMenuInterface, ModuleTabInterface
{
    use EditContentBlockTrait;
    use ModuleTabTrait;
    use ModuleConfigTrait;
    use ModuleMenuTrait;

    private HtmlService $html_service;

    private TreeService $tree_service;

    public function __construct(HtmlService $html_service, TreeService $tree_service)
    {
        $this->html_service = $html_service;
        $this->tree_service = $tree_service;
    }

    protected AccessLevel $access_level = AccessLevel::Hidden;

    public function description(): string
    {
        /* I18N: Description of the “Stories” module */
        return I18N::translate('Add narrative stories to individuals in the family tree.');
    }

    /**
     * The default position for this menu.  It can be changed in the control panel.
     */
    public function defaultMenuOrder(): int
    {
        return 7;
    }

    /**
     * The default position for this tab.  It can be changed in the control panel.
     */
    public function defaultTabOrder(): int
    {
        return 9;
    }

    /**
     * Generate the HTML content of this tab.
     */
    public function getTabContent(Individual $individual): string
    {
        return view('modules/stories/tab', [
            'is_admin'   => Auth::isAdmin(),
            'individual' => $individual,
            'stories'    => $this->getStoriesForIndividual($individual),
            'tree'       => $individual->tree(),
        ]);
    }

    /**
     * @return array<object{block_id:int,title:string,story_body:string}>
     */
    private function getStoriesForIndividual(Individual $individual): array
    {
        $block_ids = DB::query()
            ->from('block')
            ->whereEqual('module_name', $this->name())
            ->whereEqual('xref', $individual->xref())
            ->whereEqual('gedcom_id', $individual->tree()->id())
            ->pluck('block_id');

        $stories = [];
        foreach ($block_ids as $block_id) {
            $block_id = (int) $block_id;

            // Only show this block for certain languages
            $languages = $this->getBlockSetting($block_id, 'languages');
            if ($languages === '' || in_array(I18N::languageTag(), explode(',', $languages), true)) {
                $stories[] = (object) [
                    'block_id'   => $block_id,
                    'title'      => $this->getBlockSetting($block_id, 'title'),
                    'story_body' => $this->getBlockSetting($block_id, 'story_body'),
                ];
            }
        }

        return $stories;
    }

    /**
     * Is this tab empty? If so, we don't always need to display it.
     */
    public function hasTabContent(Individual $individual): bool
    {
        return Auth::isManager($individual->tree()) || $this->getStoriesForIndividual($individual) !== [];
    }

    /**
     * A greyed out tab has no actual content, but may perhaps have
     * options to create content.
     */
    public function isGrayedOut(Individual $individual): bool
    {
        return $this->getStoriesForIndividual($individual) === [];
    }

    /**
     * Can this tab load asynchronously?
     */
    public function canLoadAjax(): bool
    {
        return false;
    }

    /**
     * A menu, to be added to the main application menu.
     */
    public function getMenu(Tree $tree): Menu|null
    {
        return new Menu($this->title(), route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'ShowList',
            'tree'    => $tree,
        ]), 'menu-story');
    }

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Stories');
    }

    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        // This module can't run without a tree
        $tree = (new RequestAttributes($request))->optionalTree();

        if (!$tree instanceof Tree) {
            $tree = $this->tree_service->all()->first();
            if ($tree instanceof Tree) {
                return redirect(route(ModuleAction::class, ['module' => $this->name(), 'action' => 'Admin', 'tree' => $tree]));
            }

            return redirect(route(ControlPanel::class));
        }

        $stories = $this->storyBlocks($tree)
            ->select('*')
            ->orderBy(DB::ascending('xref'))
            ->get();

        foreach ($stories as $story) {
            $block_id = (int) $story->block_id;
            $xref     = (string) $story->xref;

            $story->individual = Registry::individualFactory()->make($xref, $tree);
            $story->title      = $this->getBlockSetting($block_id, 'title');
            $story->languages  = $this->getBlockSetting($block_id, 'languages');
        }

        $tree_names = $this->tree_service->all()
            ->map(static fn (Tree $tree): string => $tree->title());

        return $this->viewResponse('modules/stories/config', [
            'module'     => $this->name(),
            'stories'    => $stories,
            'title'      => $this->title() . ' — ' . $tree->title(),
            'tree'       => $tree,
            'tree_names' => $tree_names,
        ]);
    }

    private function storyBlocks(Tree $tree): QueryBuilder
    {
        return DB::query(table: 'block')
            ->whereEqual('module_name', $this->name())
            ->whereEqual('gedcom_id', $tree->id());
    }

    public function getAdminEditAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $context  = new RequestAttributes($request);
        $tree     = $context->tree();
        $block_id = $this->blockId($request, allow_new: true);
        $query    = new RequestQuery($request);
        $validate = new Validate();
        $url      = LocalUrl::tryFrom($query->string('url', ''), $context->baseUrl());

        if ($block_id === 0) {
            // Creating a new story
            $story_title = '';
            $story_body  = '';
            $languages   = [];
            $xref        = $query->string('xref', '');
            if ($xref !== '') {
                $validate->xref($xref, 'xref');
            }
            $title       = I18N::translate('Add a story') . ' — ' . e($tree->title());
        } else {
            // Editing an existing story
            $xref = (string) $this->contentBlock($this->storyBlocks($tree), $block_id)->xref;

            $story_title = $this->getBlockSetting($block_id, 'title');
            $story_body  = $this->getBlockSetting($block_id, 'story_body');
            $languages   = explode(',', $this->getBlockSetting($block_id, 'languages'));
            $title       = I18N::translate('Edit the story') . ' — ' . e($tree->title());
        }

        $individual = Registry::individualFactory()->make($xref, $tree);

        return $this->viewResponse('modules/stories/edit', [
            'block_id'    => $block_id,
            'languages'   => $languages,
            'story_body'  => $story_body,
            'story_title' => $story_title,
            'title'       => $title,
            'tree'        => $tree,
            'url'         => $url->value ?? '',
            'individual'  => $individual,
        ]);
    }

    public function postAdminEditAction(ServerRequestInterface $request): ResponseInterface
    {
        $context     = new RequestAttributes($request);
        $tree        = $context->tree();
        $block_id    = $this->blockId($request, allow_new: true);
        $fields      = new RequestBody($request);
        $validate    = new Validate();
        $xref        = $validate->xref($fields->string('xref'), 'xref');
        $story_body  = $this->html_service->sanitize($fields->string('story_body'));
        $story_title = $fields->string('story_title');
        $languages   = $this->blockLanguages($fields->array('languages', []));
        $url         = LocalUrl::tryFrom($fields->string('url', ''), $context->baseUrl());

        if ($block_id !== 0) {
            $blocks = $this->storyBlocks($tree);
            $this->contentBlock($blocks->forUpdate(), $block_id);
            $blocks->whereEqual('block_id', $block_id)->update(['xref' => $xref]);
        } else {
            $block_id = DB::query(table: 'block')->insertGetId([
                'gedcom_id'   => $tree->id(),
                'xref'        => $xref,
                'module_name' => $this->name(),
                'block_order' => 0,
            ], 'block_id');
        }

        $this->setBlockSetting($block_id, 'story_body', $story_body);
        $this->setBlockSetting($block_id, 'title', $story_title);
        $this->setBlockSetting($block_id, 'languages', $languages);

        return redirect($url->value ?? route(ModuleAction::class, ['module' => $this->name(), 'action' => 'Admin', 'tree' => $tree]));
    }

    public function postAdminDeleteAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = (new RequestAttributes($request))->tree();
        $this->deleteContentBlock($this->storyBlocks($tree), $this->blockId($request));

        $url = route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'Admin',
            'tree'    => $tree,
        ]);

        return redirect($url);
    }

    public function getShowListAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = (new RequestAttributes($request))->tree();

        $stories = $this->storyBlocks($tree)
            ->select('*')
            ->get(in: Collection::class)
            ->map(function (object $story) use ($tree): object {
                $block_id = (int) $story->block_id;
                $xref     = (string) $story->xref;

                $story->individual = Registry::individualFactory()->make($xref, $tree);
                $story->title      = $this->getBlockSetting($block_id, 'title');
                $story->languages  = $this->getBlockSetting($block_id, 'languages');

                return $story;
            })
                // Filter non-existent and private individuals.
            ->filter(static fn (object $story): bool => $story->individual instanceof Individual && $story->individual->canShow())
                // Filter foreign languages.
            ->filter(static fn (object $story): bool => $story->languages === '' || in_array(I18N::languageTag(), explode(',', $story->languages), true));

        return $this->viewResponse('modules/stories/list', [
            'stories' => $stories,
            'title'   => $this->title(),
            'tree'    => $tree,
        ]);
    }
}
