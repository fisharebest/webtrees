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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function implode;
use function redirect;
use function route;

use const PHP_INT_MAX;

trait EditContentBlockTrait
{
    private function blockId(ServerRequestInterface $request, bool $allow_new = false): int
    {
        $default  = $allow_new ? 0 : null;
        $block_id = (new RequestQuery($request))->integer('block_id', $default);
        (new Validate())->between($block_id, $allow_new ? 0 : 1, PHP_INT_MAX, 'block_id');

        return $block_id;
    }

    /** @param array<mixed> $languages */
    private function blockLanguages(array $languages): string
    {
        $validate = new Validate();
        $validate->stringList($languages, 'languages');

        $active = I18N::activeLanguages();
        foreach ($languages as $language) {
            $validate->inArrayKeys($language, $active, 'languages');
        }

        return implode(',', $languages);
    }

    private function contentBlock(QueryBuilder $blocks, int $block_id): object
    {
        return $blocks->select('block_order', 'gedcom_id', 'xref')
            ->whereEqual('block_id', $block_id)
            ->first() ?? throw new HttpNotFoundException();
    }

    private function deleteContentBlock(QueryBuilder $blocks, int $block_id): void
    {
        $this->contentBlock($blocks->forUpdate(), $block_id);
        DB::query(table: 'block_setting')->whereEqual('block_id', $block_id)->delete();
        $blocks->whereEqual('block_id', $block_id)->delete();
    }

    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $fields = new RequestBody($request);
        $name   = $fields->string('tree');
        $tree   = $this->tree_service->all()->get($name);
        if (!$tree instanceof Tree) {
            throw new HttpNotFoundException();
        }

        return redirect(route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'Admin',
            'tree'   => $tree,
        ]));
    }
}
