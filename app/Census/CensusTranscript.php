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

namespace Fisharebest\Webtrees\Census;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Validate;

use function array_is_list;
use function count;
use function is_array;
use function is_string;

final readonly class CensusTranscript
{
    public string $citation;
    /** @var list<list<string>> */
    public array $columns;
    public string $notes;
    public string $place;
    public string $title;
    /** @var list<string> */
    public array $xrefs;

    /** @param array<mixed> $data */
    public function __construct(public CensusInterface $census, array $data)
    {
        $this->citation = self::field($data, 'citation');
        $this->notes    = self::field($data, 'notes');
        $this->place    = self::field($data, 'place');
        $this->title    = self::field($data, 'title');

        $validate = new Validate();
        $xrefs    = $data['xrefs'] ?? null;
        $columns  = $data['columns'] ?? null;
        if (
            !is_array($xrefs) || $xrefs === [] ||
            !is_array($columns) || !array_is_list($columns) ||
            count($columns) !== count($census->columns())
        ) {
            throw new HttpBadRequestException('Invalid census table.');
        }

        $validate->stringList($xrefs, 'census[xrefs]');
        foreach ($xrefs as $xref) {
            // A transcript can include people who are not in the tree.
            if ($xref !== '') {
                $validate->xref($xref, 'census[xrefs]');
            }
        }

        $cells = [];
        foreach ($columns as $column) {
            if (!is_array($column) || !$validate->isStringList($column) || count($column) !== count($xrefs)) {
                throw new HttpBadRequestException('Invalid census column.');
            }

            $cells[] = $column;
        }

        $this->columns = $cells;
        $this->xrefs   = $xrefs;
    }

    /** @param array<mixed> $data */
    private static function field(array $data, string $name): string
    {
        $value = $data[$name] ?? null;
        if (!is_string($value)) {
            throw new HttpBadRequestException('Invalid census field: ' . $name);
        }

        return $value;
    }
}
