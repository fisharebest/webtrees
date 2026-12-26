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

use Fisharebest\Webtrees\Http\Controllers\AutoCompletePlace;
use Fisharebest\Webtrees\Module\FixPlaceNames;
use Fisharebest\Webtrees\Services\DataFixService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function e;
use function route;
use function substr_count;

#[CoversClass(FixPlaceNames::class)]
class FixPlaceNamesTest extends TestCase
{
    public function testSearchAndReplaceSuggestPlacesFromTheSelectedTree(): void
    {
        self::createDatabase();

        $tree    = (new TreeService(new GedcomImportService()))->create('places', 'Places');
        $module  = new FixPlaceNames(new DataFixService());
        $options = $module->fixOptions($tree);
        $url     = route(AutoCompletePlace::class, ['tree' => $tree->name()]);

        self::assertSame(2, substr_count($options, 'data-wt-autocomplete-url="' . e($url) . '"'));
    }
}
