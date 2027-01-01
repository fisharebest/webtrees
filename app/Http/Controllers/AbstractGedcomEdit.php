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

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Validate;

use function count;

abstract class AbstractGedcomEdit
{
    use ViewResponseTrait;

    public function __construct(
        protected GedcomEditService $gedcom_edit_service,
        private Validate $validate,
    ) {
    }

    /**
     * @param array<mixed> $levels
     * @param array<mixed> $tags
     * @param array<mixed> $values
     */
    protected function formGedcom(
        string $record_type,
        array $levels,
        array $tags,
        array $values,
        string $prefix = '',
        bool $append = true,
    ): string {
        $this->validate->stringList($levels, $prefix . 'levels');
        $this->validate->stringList($tags, $prefix . 'tags');
        $this->validate->stringList($values, $prefix . 'values');

        if (count($levels) !== count($tags) || count($levels) !== count($values)) {
            throw new HttpBadRequestException('Each GEDCOM line requires a level, a tag and a value.');
        }

        return $this->gedcom_edit_service->editLinesToGedcom($record_type, $levels, $tags, $values, $append);
    }
}
