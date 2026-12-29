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

use function array_is_list;
use function assert;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function preg_split;
use function str_replace;
use function strcasecmp;
use function substr;
use function substr_count;
use function substr_replace;

final readonly class Surname
{
    /** @var list<string> Ordered index components, not alternative display names. */
    public array $components;

    /** @param array<string> $components */
    public function __construct(
        public string $display,
        array $components,
    ) {
        assert(array_is_list($components));
        $this->components = $components;
    }

    public static function fromNormalizedName(string $name, string $surn): self
    {
        $display = preg_match('/\/.*\//', $name, $match) === 1 ? str_replace('/', '', $match[0]) : '';

        if ($surn !== '') {
            $components = preg_split('/ *, */', $surn);
        } else {
            // Only slash pairs delimit components. Spaces and hyphens may belong to one surname.
            preg_match_all('/\/([^\/]*)\//', $name, $matches);
            $components = $matches[1];
            foreach ($components as $key => $component) {
                // Remove lower-case prefixes such as "van de", "d'" and "'t".
                $components[$key] = preg_replace('/^(?:[a-z]+ |[a-z]+\' ?|\'[a-z]+ )+/', '', $component);
            }
        }

        foreach ($components as $key => $component) {
            // Scottish "Mc" and "Mac " prefixes both sort under "Mac".
            if (strcasecmp(substr($component, 0, 2), 'Mc') === 0) {
                $components[$key] = substr_replace($component, 'Mac', 0, 2);
            } elseif (strcasecmp(substr($component, 0, 4), 'Mac ') === 0) {
                $components[$key] = substr_replace($component, 'Mac', 0, 4);
            }
        }

        return new self($display, $components);
    }

    public static function indexKey(string $base, string $display = ''): string
    {
        return I18N::strtoupper(I18N::language()->normalize($base === '' ? $display : $base));
    }

    public function isAbsent(): bool
    {
        return $this->components === [];
    }

    public static function normalizeName(string $name): string
    {
        if (substr_count($name, '/') % 2 === 1) {
            $name .= '/';
        }

        return str_replace('//', '/' . Individual::NOMEN_NESCIO . '/', $name);
    }
}
