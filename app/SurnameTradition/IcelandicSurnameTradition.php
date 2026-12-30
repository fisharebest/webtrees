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

namespace Fisharebest\Webtrees\SurnameTradition;

use Fisharebest\Webtrees\Elements\NameType;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Webtrees;

use function array_keys;
use function count;
use function preg_match;
use function str_contains;
use function trim;

/**
 * A patronym consists of the father's given name in the genitive and the child's suffix.
 */
class IcelandicSurnameTradition extends DefaultSurnameTradition
{
    public function name(): string
    {
        return I18N::translateContext('Surname tradition', 'Icelandic');
    }

    public function description(): string
    {
        /* I18N: In the Icelandic surname tradition, ... */
        return I18N::translate('Children take a patronym instead of a surname.');
    }

    /**
     * A default/empty name
     */
    public function defaultName(): string
    {
        return '';
    }

    /**
     * @return array{M: array<string,string>, F: array<string,string>, patronym_stems: array<string,string>}
     */
    private static function givenNames(): array
    {
        static $names = null;

        return $names ??= require Webtrees::ROOT_DIR . 'resources/data/icelandic-given-names.php';
    }

    /**
     * @return list<string>
     */
    public function newChildNames(Individual|null $father, Individual|null $mother, Sex $sex): array
    {
        $suffix = match ($sex) {
            Sex::Male   => 'son',
            Sex::Female => 'dóttir',
            default     => '',
        };

        if ($suffix !== '' && preg_match(self::REGEX_GIVN, $this->extractName($father), $match) === 1) {
            $names    = self::givenNames();
            $given    = $match['GIVN'];
            $genitive = $names['patronym_stems'][$given] ?? $names['M'][$given] ?? null;

            if ($genitive !== null) {
                $surname = $genitive . $suffix;

                return [
                    $this->buildName('/' . $surname . '/', ['TYPE' => NameType::VALUE_BIRTH, 'SURN' => $surname]),
                ];
            }
        }

        return [
            $this->buildName('', ['TYPE' => NameType::VALUE_BIRTH]),
        ];
    }

    /**
     * @return list<string>
     */
    public function newParentNames(Individual $child, Sex $sex): array
    {
        $name = $this->extractName($child);

        // Older records may have an undelimited patronym at the end of NAME.
        if (str_contains($name, '/')) {
            preg_match(self::REGEX_SURN, $name, $match);
            $name = $match['SURN'] ?? '';
        }

        if (preg_match('~(?:^| )([^ /]+)(?:son|dóttir|dottir)$~', trim($name), $match) === 1) {
            $dictionary = self::givenNames();
            $genitive   = $match[1];
            $names      = array_keys($dictionary[$sex->value] ?? [], $genitive, true);

            if ($sex === Sex::Male) {
                $names = [...$names, ...array_keys($dictionary['patronym_stems'], $genitive, true)];
            }

            // Different given names can share a genitive, e.g. Finn and Finnur.
            if (count($names) === 1) {
                return [
                    $this->buildName($names[0], ['TYPE' => NameType::VALUE_BIRTH, 'GIVN' => $names[0]]),
                ];
            }
        }

        return [
            $this->buildName('', ['TYPE' => NameType::VALUE_BIRTH]),
        ];
    }

    /**
     * @return list<string>
     */
    public function newSpouseNames(Individual $spouse, Sex $sex): array
    {
        return [
            $this->buildName('', ['TYPE' => NameType::VALUE_BIRTH]),
        ];
    }
}
