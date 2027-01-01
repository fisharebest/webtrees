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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\CensusAssistantModule;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function redirect;

final class EditFact extends AbstractGedcomEdit
{
    public function __construct(
        GedcomEditService $gedcom_edit_service,
        private ModuleService $module_service,
        Validate $validate,
    ) {
        parent::__construct($gedcom_edit_service, $validate);
    }

    public function get(
        Tree $tree,
        GedcomRecord $record,
        UserInterface $user,
        string $fact_id,
        LocalUrl|null $url = null,
        bool $include_hidden = false,
    ): ResponseInterface {
        Auth::checkEditAccess($record);

        // Find the fact to edit
        $fact = $record->facts()->first(fn (Fact $fact): bool => $fact->id() === $fact_id && $fact->canEdit());

        if ($fact === null) {
            return redirect($record->url());
        }

        $gedcom = $this->gedcom_edit_service->insertMissingFactSubtags($fact, true);
        $title  = $record->fullName() . ' - ' . $fact->label();

        return $this->viewResponse('edit/edit-fact', [
            'can_edit_raw' => Auth::canEditRawGedcom($tree, $user),
            'fact'         => $fact,
            'gedcom'       => $gedcom,
            'show_all'     => $include_hidden,
            'title'        => $title,
            'tree'         => $tree,
            'url'          => $url->value ?? $record->url(),
        ]);
    }

    /**
     * @param array<mixed> $levels
     * @param array<mixed> $tags
     * @param array<mixed> $values
     * @param array<mixed> $census
     */
    public function post(
        Tree $tree,
        GedcomRecord $record,
        string $fact_id,
        array $levels,
        array $tags,
        array $values,
        bool $keep_chan = false,
        LocalUrl|null $url = null,
        array $census = [],
    ): ResponseInterface {
        Auth::checkEditAccess($record);

        $gedcom = $this->formGedcom($record::RECORD_TYPE, $levels, $tags, $values, append: false);

        if ($census !== [] && $record instanceof Individual) {
            $census_assistant = $this->module_service->findByInterface(CensusAssistantModule::class)->first();

            if ($census_assistant instanceof CensusAssistantModule) {
                $gedcom = $census_assistant->updateCensusAssistant($census, $record, $fact_id, $gedcom, $keep_chan);
            }
        }

        if ($gedcom !== '') {
            if ($fact_id === 'new') {
                $record->createFact($gedcom, !$keep_chan);
            } else {
                $record->updateFact($fact_id, $gedcom, !$keep_chan);
            }
        } elseif ($fact_id !== 'new') {
            $record->deleteFact($fact_id, !$keep_chan);
        }

        return redirect($url->value ?? $record->url());
    }
}
