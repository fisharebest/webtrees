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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\ControlPanel;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Services\HtmlService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

use function in_array;
use function is_string;
use function redirect;
use function route;

class FrequentlyAskedQuestionsModule extends AbstractModule implements ModuleConfigInterface, ModuleMenuInterface
{
    use ModuleConfigTrait;
    use ModuleMenuTrait;

    private HtmlService $html_service;

    private TreeService $tree_service;

    public function __construct(HtmlService $html_service, TreeService $tree_service)
    {
        $this->html_service = $html_service;
        $this->tree_service = $tree_service;
    }

    public function title(): string
    {
        /* I18N: Name of a module. Abbreviation for “Frequently Asked Questions” */
        return I18N::translate('FAQ');
    }

    public function description(): string
    {
        /* I18N: Description of the “FAQ” module */
        return I18N::translate('A list of frequently asked questions and answers.');
    }

    /**
     * The default position for this menu.  It can be changed in the control panel.
     */
    public function defaultMenuOrder(): int
    {
        return 8;
    }

    /**
     * A menu, to be added to the main application menu.
     */
    public function getMenu(Tree $tree): Menu|null
    {
        if ($this->faqsExist($tree, I18N::languageTag())) {
            return new Menu($this->title(), route(ModuleAction::class, [
                'module' => $this->name(),
                'action' => 'Show',
                'tree'   => $tree->name(),
            ]), 'menu-faq');
        }

        return null;
    }

    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        // This module can't run without a tree
        $tree = Validator::attributes($request)->treeOptional();

        if (!$tree instanceof Tree) {
            $trees = $this->tree_service->all();

            $tree = $trees->get(Site::getPreference('DEFAULT_GEDCOM')) ?? $trees->first();

            if ($tree instanceof Tree) {
                return redirect(route(ModuleAction::class, ['module' => $this->name(), 'action' => 'Admin', 'tree' => $tree->name()]));
            }

            return redirect(route(ControlPanel::class));
        }

        $faqs = $this->faqsForTree($tree)->array();

        $min_block_order = (int) DB::query()
            ->from('block')
            ->whereEqual('module_name', $this->name())
            ->whereNested(static fn (QueryBuilder $query): QueryBuilder => $query
                ->whereNull('gedcom_id')
                ->orWhereEqual('gedcom_id', $tree->id()))
            ->orderBy(DB::ascending('block_order'))
            ->value('block_order');

        $max_block_order = (int) DB::query()
            ->from('block')
            ->whereEqual('module_name', $this->name())
            ->whereNested(static fn (QueryBuilder $query): QueryBuilder => $query
                ->whereNull('gedcom_id')
                ->orWhereEqual('gedcom_id', $tree->id()))
            ->orderBy(DB::descending('block_order'))
            ->value('block_order');

        $title = I18N::translate('Frequently asked questions') . ' — ' . $tree->title();

        return $this->viewResponse('modules/faq/config', [
            'action'          => route(ModuleAction::class, ['module' => $this->name(), 'action' => 'Admin']),
            'faqs'            => $faqs,
            'max_block_order' => $max_block_order,
            'min_block_order' => $min_block_order,
            'module'          => $this->name(),
            'title'           => $title,
            'tree'            => $tree,
            'tree_names'      => $this->tree_service->titles(),
        ]);
    }

    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        return redirect(route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'Admin',
            'tree'   => Validator::parsedBody($request)->string('tree'),
        ]));
    }

    public function postAdminDeleteAction(ServerRequestInterface $request): ResponseInterface
    {
        $block_id = Validator::queryParams($request)->integer('block_id');

        DB::query(table: 'block_setting')
            ->whereEqual('block_id', $block_id)
            ->delete();

        DB::query(table: 'block')
            ->whereEqual('block_id', $block_id)
            ->delete();

        $url = route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'Admin',
        ]);

        return redirect($url);
    }

    public function postAdminMoveDownAction(ServerRequestInterface $request): ResponseInterface
    {
        $block_id = Validator::queryParams($request)->integer('block_id');

        $block_order = DB::query()
            ->from('block')
            ->whereEqual('block_id', $block_id)
            ->value('block_order');

        if ($block_order === null) {
            return response();
        }

        $swap_block = DB::query()
            ->select('*')
            ->from('block')
            ->whereEqual('module_name', $this->name())
            ->whereGreaterThan('block_order', (int) $block_order)
            ->orderBy(DB::ascending('block_order'))
            ->first();

        if ($swap_block !== null) {
            DB::query(table: 'block')
                ->whereEqual('block_id', $block_id)
                ->update([
                    'block_order' => $swap_block->block_order,
                ]);

            DB::query(table: 'block')
                ->whereEqual('block_id', $swap_block->block_id)
                ->update([
                    'block_order' => $block_order,
                ]);
        }

        return response();
    }

    public function postAdminMoveUpAction(ServerRequestInterface $request): ResponseInterface
    {
        $block_id = Validator::queryParams($request)->integer('block_id');

        $block_order = DB::query()
            ->from('block')
            ->whereEqual('block_id', $block_id)
            ->value('block_order');

        if ($block_order === null) {
            return response();
        }

        $swap_block = DB::query()
            ->select('*')
            ->from('block')
            ->whereEqual('module_name', $this->name())
            ->whereLessThan('block_order', (int) $block_order)
            ->orderBy(DB::descending('block_order'))
            ->first();

        if ($swap_block !== null) {
            DB::query(table: 'block')
                ->whereEqual('block_id', $block_id)
                ->update([
                    'block_order' => $swap_block->block_order,
                ]);

            DB::query(table: 'block')
                ->whereEqual('block_id', $swap_block->block_id)
                ->update([
                    'block_order' => $block_order,
                ]);
        }

        return response();
    }

    public function getAdminEditAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $block_id = Validator::queryParams($request)->integer('block_id', 0);

        if ($block_id === 0) {
            // Creating a new faq
            $header      = '';
            $body        = '';
            $gedcom_id   = null;
            $block_order = 1 + (int) DB::query()
                ->from('block')
                ->whereEqual('module_name', $this->name())
                ->orderBy(DB::descending('block_order'))
                ->value('block_order');

            $languages = [];

            $title = I18N::translate('Add an FAQ');
        } else {
            // Editing an existing faq
            $header      = $this->getBlockSetting($block_id, 'header');
            $body        = $this->getBlockSetting($block_id, 'faqbody');
            $gedcom_id = DB::query()
                ->from('block')
                ->whereEqual('block_id', $block_id)
                ->value('gedcom_id');
            $block_order = DB::query()
                ->from('block')
                ->whereEqual('block_id', $block_id)
                ->value('block_order');

            $languages = explode(',', $this->getBlockSetting($block_id, 'languages'));

            $title = I18N::translate('Edit the FAQ');
        }

        $gedcom_ids = $this->tree_service->all()
            ->mapWithKeys(static fn (Tree $tree): array => [$tree->id() => $tree->title()])
            ->array();

        $gedcom_ids = ['' => I18N::translate('All')] + $gedcom_ids;

        return $this->viewResponse('modules/faq/edit', [
            'block_id'    => $block_id,
            'block_order' => $block_order,
            'header'      => $header,
            'body'        => $body,
            'languages'   => $languages,
            'title'       => $title,
            'gedcom_id'   => $gedcom_id,
            'gedcom_ids'  => $gedcom_ids,
        ]);
    }

    public function postAdminEditAction(ServerRequestInterface $request): ResponseInterface
    {
        $block_id    = Validator::queryParams($request)->integer('block_id', 0);
        $body        = Validator::parsedBody($request)->string('body');
        $header      = Validator::parsedBody($request)->string('header');
        $languages   = Validator::parsedBody($request)->list('languages');
        $gedcom_id   = Validator::parsedBody($request)->string('gedcom_id');
        $block_order = Validator::parsedBody($request)->integer('block_order');

        if ($gedcom_id === '') {
            $gedcom_id = null;
        }

        $body    = $this->html_service->sanitize($body);
        $header  = $this->html_service->sanitize($header);

        if ($block_id !== 0) {
            DB::query(table: 'block')
                ->whereEqual('block_id', $block_id)
                ->update([
                    'gedcom_id'   => $gedcom_id,
                    'block_order' => $block_order,
                ]);
        } else {
            $block_id = DB::query(table: 'block')->insertGetId([
                'gedcom_id'   => $gedcom_id,
                'module_name' => $this->name(),
                'block_order' => $block_order,
            ], 'block_id');
        }

        $this->setBlockSetting($block_id, 'faqbody', $body);
        $this->setBlockSetting($block_id, 'header', $header);
        $this->setBlockSetting($block_id, 'languages', implode(',', $languages));

        $url = route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'Admin',
        ]);

        return redirect($url);
    }

    public function getShowAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        // Filter foreign languages.
        $faqs = $this->faqsForTree($tree)
            ->filter(static fn (object $faq): bool => $faq->languages === '' || in_array(I18N::languageTag(), explode(',', $faq->languages), true))
            ->array();

        return $this->viewResponse('modules/faq/show', [
            'admin_url' => Auth::isAdmin($user) ? route(ModuleAction::class, ['module' => $this->name(), 'action' => 'Admin', 'tree' => $tree->name()]) : null,
            'faqs'      => $faqs,
            'title'     => I18N::translate('Frequently asked questions'),
            'tree'      => $tree,
        ]);
    }

    /**
     *
     * @return Collection<object{
     *     block_id: int,
     *     block_order: int,
     *     gedcom_id: int|null,
     *     header: string,
     *     faqbody: string,
     *     languages: string
     * }&\stdClass>
     */
    private function faqsForTree(Tree $tree): Collection
    {
        return DB::query()
            ->select('block.block_id', 'block_order', 'gedcom_id', 'bs1.setting_value AS header', 'bs2.setting_value AS faqbody', 'bs3.setting_value AS languages')
            ->from('block')
            ->join('block_setting AS bs1', ['bs1.block_id' => 'block.block_id'])
            ->join('block_setting AS bs2', ['bs2.block_id' => 'block.block_id'])
            ->join('block_setting AS bs3', ['bs3.block_id' => 'block.block_id'])
            ->whereEqual('module_name', $this->name())
            ->whereEqual('bs1.setting_name', 'header')
            ->whereEqual('bs2.setting_name', 'faqbody')
            ->whereEqual('bs3.setting_name', 'languages')
            ->whereNested(static fn (QueryBuilder $query): QueryBuilder => $query
                ->whereNull('gedcom_id')
                ->orWhereEqual('gedcom_id', $tree->id()))
            ->orderBy(DB::ascending('block_order'))
            ->get(in: Collection::class)
            ->map(static function (object $row): object {
                if (!is_string($row->header) || !is_string($row->faqbody) || !is_string($row->languages)) {
                    throw new UnexpectedValueException('FAQ settings must contain text.');
                }

                return (object) [
                    'block_id'    => (int) $row->block_id,
                    'block_order' => (int) $row->block_order,
                    'gedcom_id'   => $row->gedcom_id === null ? null : (int) $row->gedcom_id,
                    'header'      => $row->header,
                    'faqbody'     => $row->faqbody,
                    'languages'   => $row->languages,
                ];
            });
    }

    private function faqsExist(Tree $tree, string $language): bool
    {
        return DB::query()
            ->select('setting_value AS languages')
            ->from('block')
            ->join('block_setting', ['block_setting.block_id' => 'block.block_id'])
            ->whereEqual('module_name', $this->name())
            ->whereEqual('setting_name', 'languages')
            ->whereNested(static fn (QueryBuilder $query): QueryBuilder => $query
                ->whereNull('gedcom_id')
                ->orWhereEqual('gedcom_id', $tree->id()))
            ->get(in: Collection::class)
            ->filter(static fn (object $faq): bool => $faq->languages === '' || in_array($language, explode(',', $faq->languages), true))
            ->isNotEmpty();
    }
}
