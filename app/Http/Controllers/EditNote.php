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
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function preg_replace;
use function redirect;
use function str_replace;
use function str_starts_with;
use function strtr;

final class EditNote
{
    use ViewResponseTrait;

    public function get(Tree $tree, Note $note): ResponseInterface
    {
        Auth::checkEditAccess($note);

        return $this->viewResponse('edit/shared-note', [
            'note'  => $note,
            'title' => I18N::translate('Edit the shared note'),
            'tree'  => $tree,
        ]);
    }

    public function post(Tree $tree, Note $note, string $text): ResponseInterface
    {
        Auth::checkEditAccess($note);

        // Convert HTML line endings to GEDCOM continuations
        $text = strtr($text, ["\r\n" => "\n1 CONT "]);

        if ($text === '' || str_starts_with($text, "\n")) {
            $separator = '';
        } else {
            $separator = ' ';
        }

        // "\" and "$" are significant in preg replacement strings, so escape them.
        $text = str_replace(['\\', '$'], ['\\\\', '\\$'], $text);

        $gedrec = preg_replace(
            '/^0 @' . $note->xref() . '@ NOTE.*(\n1 CONT.*)*/',
            '0 @' . $note->xref() . '@ NOTE' . $separator . $text,
            $note->gedcom()
        );

        $note->updateRecord($gedrec, true);

        return redirect($note->url());
    }
}
