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

namespace Fisharebest\Webtrees\Report;

use Fisharebest\Webtrees\Validate;

use function array_fill_keys;
use function array_keys;

final readonly class ReportOptions
{
    /** @var list<string> */
    private array $names;

    /** @var array<string,string> */
    private array $values;

    /**
     * @param array<mixed> $names
     * @param array<mixed> $values
     */
    public function __construct(
        private ReportFormat $format,
        private ReportDestination $destination,
        array $names,
        array $values,
    ) {
        $validate = new Validate();
        $validate->stringList($names, 'varnames');
        $validate->stringArray($values, 'vars');

        // PHP converts numeric form keys to integers, but report variables are named strings.
        $keys = array_keys($values + array_fill_keys($names, ''));
        $validate->stringList($keys, 'vars');
        foreach ($keys as $key) {
            $validate->notEmpty($key, 'vars');
        }

        $this->names  = $names;
        $this->values = $values;
    }

    /** @return array{destination:string, format:string, varnames:list<string>, vars:array<string,string>} */
    public function parameters(): array
    {
        return [
            'destination' => $this->destination->value,
            'format'      => $this->format->value,
            'varnames'    => $this->names,
            'vars'        => $this->values,
        ];
    }

    /** @return array<string,string> */
    public function variables(): array
    {
        // Browsers omit unchecked checkboxes from the submitted values.
        return $this->values + array_fill_keys($this->names, '');
    }
}
