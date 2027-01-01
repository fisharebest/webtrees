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
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Services\ClipboardService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function response;

final class CopyFact
{
    public function __construct(
        private ClipboardService $clipboard_service,
    ) {
    }

    public function post(Tree $tree, GedcomRecord $record, string $fact_id): ResponseInterface
    {
        Auth::checkEditAccess($record);

        foreach ($record->facts() as $fact) {
            if ($fact->id() === $fact_id) {
                $this->clipboard_service->copyFact($fact);

                $message =
                    I18N::translate('“%s“ has been copied to the clipboard.', $fact->name()) .
                    '<br>' .
                    I18N::translate('Use the “edit“ menu to paste this into another record.');

                FlashMessages::addMessage($message);
                break;
            }
        }

        return response();
    }
}
