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
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees;

use Fisharebest\Collection\Collection;

use function array_fill_keys;
use function array_keys;
use function implode;
use function preg_match;

final readonly class ResearchTasks
{
    /** @var array<string,int> */
    public array $counts;

    /** @var array<array-key,string> Space-separated filter keys for each table row. */
    public array $rows;

    /**
     * @param iterable<Individual|Family> $records
     * @param array<string,string> $labels
     */
    private function __construct(iterable $records, public array $labels)
    {
        $counts = array_fill_keys(array_keys($labels), 0);
        $rows   = [];
        foreach ($records as $key => $record) {
            $missing = $record->canShow() ? $this->missingDetails($record) : [];
            foreach ($missing as $task) {
                ++$counts[$task];
            }
            $rows[$key] = implode(' ', $missing);
        }

        $this->counts = $counts;
        $this->rows   = $rows;
    }

    /** @param Collection<Family> $families */
    public static function families(Collection $families): self
    {
        return new self($families, [
            'marriage-date'  => I18N::translate('Missing marriage date'),
            'marriage-place' => I18N::translate('Missing place of marriage'),
            'sources'        => I18N::translate('No source citations'),
        ]);
    }

    /** @param Collection<Individual> $individuals */
    public static function individuals(Collection $individuals): self
    {
        return new self($individuals, [
            'birth-date'  => I18N::translate('Missing birth date'),
            'birth-place' => I18N::translate('Missing birthplace'),
            'death-date'  => I18N::translate('Missing death date'),
            'death-place' => I18N::translate('Missing place of death'),
            'sources'     => I18N::translate('No source citations'),
        ]);
    }

    /** @return list<string> */
    private function missingDetails(Individual|Family $record): array
    {
        $missing = $this->labels;
        if ($record instanceof Individual && !$record->isDead()) {
            unset($missing['death-date'], $missing['death-place']);
        }

        $married = false;
        foreach ($record->facts([], false, null, true) as $fact) {
            $tag = $fact->tag();
            if ($tag === 'INDI:SOUR' || $tag === 'FAM:SOUR' || preg_match('/\n[2-9] SOUR \S/', $fact->gedcom()) === 1) {
                unset($missing['sources']);
            }

            $event = match ($tag) {
                'INDI:BIRT' => 'birth',
                'INDI:DEAT' => 'death',
                'FAM:MARR'  => 'marriage',
                default     => null,
            };
            if ($event === null) {
                continue;
            }
            if ($event === 'marriage') {
                $married = true;
            }
            if ($fact->date()->isOK()) {
                unset($missing[$event . '-date']);
            }
            if ($fact->place()->gedcomName() !== '') {
                unset($missing[$event . '-place']);
            }
        }

        // A family record alone does not establish that the partners married.
        if (!$married) {
            unset($missing['marriage-date'], $missing['marriage-place']);
        }

        return array_keys($missing);
    }
}
