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

namespace Fisharebest\Webtrees;

use function array_filter;
use function array_is_list;
use function assert;
use function sort;
use function str_replace;

final readonly class SurnameIndexEntry
{
    /** @var list<string> */
    public array $display_names;

    /** @var list<string> Exact spellings used to select matching records from the name index. */
    public array $base_names;

    /**
     * @param array<string> $display_names
     * @param array<string> $base_names
     */
    public function __construct(
        public string $surname,
        array $display_names,
        public int $individuals,
        array $base_names,
    ) {
        assert(array_is_list($display_names));
        assert(array_is_list($base_names));
        sort($base_names);
        $this->display_names = $display_names;
        $this->base_names    = $base_names;
    }

    public function baseLabel(): string
    {
        if ($this->surname === '' || $this->surname === Individual::NOMEN_NESCIO) {
            return $this->label();
        }

        $names = array_filter($this->base_names, static fn (string $name): bool => $name !== '');

        return $names === [] ? $this->label() : I18N::list($names);
    }

    public function label(): string
    {
        if ($this->surname === '') {
            return I18N::translate('No surname');
        }

        if ($this->surname === Individual::NOMEN_NESCIO) {
            return I18N::translate('Unknown surname');
        }

        $label = I18N::list($this->display_names);

        return str_replace(Individual::NOMEN_NESCIO, I18N::translateContext('Unknown surname', '…'), $label);
    }
}
