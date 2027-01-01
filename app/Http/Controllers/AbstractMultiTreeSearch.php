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

namespace Fisharebest\Webtrees\Http\Controllers;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;

use function in_array;

abstract class AbstractMultiTreeSearch
{
    use ViewResponseTrait;

    public function __construct(
        protected SearchService $search_service,
        private TreeService $tree_service,
        protected Validate $validate,
    ) {
    }

    /**
     * @param array<mixed> $search_trees
     * @return array{Collection<Tree>,Collection<Tree>}
     */
    protected function searchTrees(Tree $tree, array $search_trees): array
    {
        $this->validate->stringList($search_trees, 'search_trees');

        if (Site::getPreference('ALLOW_CHANGE_GEDCOM') === '1') {
            $available = $this->tree_service->all();
        } else {
            $available = new Collection([$tree->name() => $tree]);
        }

        if ($search_trees === []) {
            return [$available, new Collection([$tree])];
        }

        $names = $available->map(static fn (Tree $tree): string => $tree->name())->array();
        foreach ($search_trees as $name) {
            $this->validate->inArray($name, $names, 'search_trees');
        }

        $selected = $available->filter(static fn (Tree $tree): bool => in_array($tree->name(), $search_trees, true));

        return [$available, $selected];
    }
}
