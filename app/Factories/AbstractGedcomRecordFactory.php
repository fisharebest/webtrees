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

namespace Fisharebest\Webtrees\Factories;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;

/**
 * Make a GedcomRecord object.
 */
abstract class AbstractGedcomRecordFactory
{
    /**
     *
     * @return Collection<string>
     */
    protected function pendingChanges(Tree $tree): Collection
    {
        // Only editors can see pending changes
        if (!Auth::isEditor($tree)) {
            return new Collection();
        }

        // Caution - this cache can be overwritten by GedcomExportService
        return Registry::cache()
            ->array()
            ->remember(self::class . $tree->id(), static fn (): Collection => DB::query()
                ->from('change')
                ->whereEqual('gedcom_id', $tree->id())
                ->whereEqual('status', ChangeStatus::Pending->value)
                ->orderBy(DB::ascending('change_id'))
                ->pluck('new_gedcom', 'xref', in: Collection::class));
    }
}
