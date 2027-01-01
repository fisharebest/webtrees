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

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Webtrees\Census\Census;
use Fisharebest\Webtrees\Census\CensusInterface;
use Fisharebest\Webtrees\Census\CensusTranscript;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_keys;
use function array_unique;
use function count;
use function e;
use function get_class;
use function is_string;
use function preg_match;
use function preg_replace;
use function response;
use function str_repeat;
use function str_replace;
use function strtr;
use function view;

class CensusAssistantModule extends AbstractModule
{
    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Census assistant');
    }

    public function description(): string
    {
        /* I18N: Description of the “Census assistant” module */
        return I18N::translate('An alternative way to enter census transcripts and link them to individuals.');
    }

    public function postCensusHeaderAction(ServerRequestInterface $request): ResponseInterface
    {
        $fields       = new RequestBody($request);
        $census_class = $fields->string('census');

        $html = $this->censusTableHeader($this->census($census_class));

        return response($html);
    }

    public function postCensusIndividualAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = (new RequestAttributes($request))->tree();
        $fields     = new RequestBody($request);
        $validate   = new Validate();
        $census     = $this->census($fields->string('census'));
        $xref       = $fields->string('xref', '');
        $head_xref  = $fields->string('head', '');
        $individual = $xref === '' ? null : Registry::individualFactory()->make($validate->xref($xref, 'xref'), $tree);
        $head       = $head_xref === '' ? null : Registry::individualFactory()->make($validate->xref($head_xref, 'head'), $tree);

        // Generate columns (e.g. relationship name) using the correct language.
        I18N::init($census->censusLanguage());

        if ($individual instanceof Individual) {
            // No head-of-household?  Create a fake one.
            $head ??= Registry::individualFactory()->new('X', '0 @X@ INDI', null, $tree);

            $html = $this->censusTableRow($census, $individual, $head);
        } else {
            $html = $this->censusTableEmptyRow($census);
        }

        return response($html);
    }

    public function createCensusAssistant(Individual $individual): string
    {
        return view('modules/census-assistant', [
            'individual' => $individual,
        ]);
    }

    /** @param array<mixed> $data */
    public function updateCensusAssistant(array $data, Individual $individual, string $fact_id, string $gedcom, bool $keep_chan): string
    {
        // The hidden assistant submits its headings even when no rows were added.
        if (!isset($data['xrefs']) && !isset($data['columns'])) {
            return $gedcom;
        }

        if (!is_string($data['class'] ?? null) || preg_match('/^1 CENS(?:[ \n]|$)/', $gedcom) !== 1) {
            throw new HttpBadRequestException('Invalid census');
        }

        $transcript  = new CensusTranscript($this->census($data['class']), $data);
        $note_text   = $this->createNoteText($transcript);
        $note_gedcom = '0 @@ NOTE ' . str_replace("\n", "\n1 CONT ", $note_text);
        $note        = $individual->tree()->createRecord($note_gedcom);
        $gedcom     .= "\n2 NOTE @" . $note->xref() . '@';

        // Age and occupation belong only to the individual being edited.
        $household_gedcom = preg_replace('/\n2 (?:AGE|OCCU) .*/', '', $gedcom);
        foreach (array_unique($transcript->xrefs) as $xref) {
            if ($xref === '' || $xref === $individual->xref()) {
                continue;
            }

            $record = Registry::individualFactory()->make($xref, $individual->tree());
            if (!$record instanceof Individual || !$record->canEdit()) {
                continue;
            }

            $fact = $record->facts(['CENS'])->first(static fn (Fact $fact): bool => $fact->id() === $fact_id);
            if ($fact === null) {
                $record->createFact($household_gedcom, !$keep_chan);
            } elseif ($fact->canEdit()) {
                $record->updateFact($fact_id, $household_gedcom, !$keep_chan);
            }
        }

        return $gedcom;
    }

    private function census(string $census_class): CensusInterface
    {
        foreach (Census::censusPlaces(I18N::languageTag()) as $census_place) {
            foreach ($census_place->allCensusDates() as $census) {
                if (get_class($census) === $census_class) {
                    return $census;
                }
            }
        }

        throw new HttpBadRequestException('Invalid census');
    }

    private function createNoteText(CensusTranscript $transcript): string
    {
        $text = $transcript->title;

        if ($transcript->citation !== '') {
            $text .= "\n" . $transcript->citation;
        }

        if ($transcript->place !== '') {
            $text .= "\n" . $transcript->place;
        }

        $text .= "\n\n|";

        foreach ($transcript->census->columns() as $column) {
            $text .= ' ' . $column->abbreviation() . ' |';
        }

        $text .= "\n|" . str_repeat(' ----- |', count($transcript->columns));

        foreach (array_keys($transcript->xrefs) as $key) {
            $text .= "\n|";

            foreach ($transcript->columns as $column) {
                $text .= ' ' . $column[$key] . ' |';
            }
        }

        if ($transcript->notes !== '') {
            $text .= "\n\n" . strtr($transcript->notes, ["\r" => '']);
        }

        return $text;
    }

    /**
     * Generate an HTML row of data for the census header
     * Add prefix cell (store XREF and drag/drop)
     * Add suffix cell (delete button)
     */
    protected function censusTableHeader(CensusInterface $census): string
    {
        $html = '';
        foreach ($census->columns() as $column) {
            $html .= '<th class="wt-census-assistant-field" title="' . $column->title() . '">' . $column->abbreviation() . '</th>';
        }

        return '<tr class="wt-census-assistant-row"><th hidden></th>' . $html . '<th></th></tr>';
    }

    /**
     * Generate an HTML row of data for the census
     * Add prefix cell (store XREF and drag/drop)
     * Add suffix cell (delete button)
     */
    public function censusTableEmptyRow(CensusInterface $census): string
    {
        $html = '<td class="wt-census-assistant-field" hidden><input type="hidden" name="census[xrefs][]"></td>';

        foreach ($census->columns() as $n => $column) {
            $html .= '<td class="wt-census-assistant-field p-0"><input class="form-control wt-census-assistant-form-control p-0" type="text" name="census[columns][' . $n . '][]"></td>';
        }

        $html .= '<td class="wt-census-assistant-field"><a href="#" title="' . I18N::translate('Remove') . '">' . view('icons/delete') . '</a></td>';

        return '<tr class="wt-census-assistant-row">' . $html . '</tr>';
    }

    /**
     * Generate an HTML row of data for the census
     * Add prefix cell (store XREF and drag/drop)
     * Add suffix cell (delete button)
     */
    public function censusTableRow(CensusInterface $census, Individual $individual, Individual $head): string
    {
        $html = '<td class="wt-census-assistant-field" hidden><input type="hidden" name="census[xrefs][]" value="' . e($individual->xref()) . '"></td>';

        foreach ($census->columns() as $n => $column) {
            $html .= '<td class="wt-census-assistant-field p-0"><input class="form-control wt-census-assistant-form-control p-0" type="text" value="' . $column->generate($individual, $head) . '" name="census[columns][' . $n . '][]"></td>';
        }

        $html .= '<td class="wt-census-assistant-field"><a href="#" title="' . I18N::translate('Remove') . '">' . view('icons/delete') . '</a></td>';

        return '<tr class="wt-census-assistant-row">' . $html . '</tr>';
    }
}
