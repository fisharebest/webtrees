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

use Fisharebest\Encoding\ANSEL;
use Fisharebest\Encoding\ASCII;
use Fisharebest\Encoding\UTF16BE;
use Fisharebest\Encoding\UTF8;
use Fisharebest\Encoding\Windows1252;
use Fisharebest\Webtrees\Services\GedcomExportService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

final class ExportGedcomClient
{
    public function __construct(
        private GedcomExportService $gedcom_export_service,
        private Validate $validate,
    ) {
    }

    public function post(
        Tree $tree,
        string $filename,
        string $format,
        string $privacy,
        string $encoding,
        string $line_endings,
    ): ResponseInterface {
        $this->validate->inArray($format, ['gedcom', 'zip', 'zipmedia', 'gedzip'], 'format');
        $this->validate->inArray($privacy, ['none', 'gedadmin', 'user', 'visitor'], 'privacy');
        $this->validate->inArray($encoding, [UTF8::NAME, UTF16BE::NAME, ANSEL::NAME, ASCII::NAME, Windows1252::NAME], 'encoding');
        $this->validate->inArray($line_endings, ['CRLF', 'LF'], 'line_endings');

        return $this->gedcom_export_service->downloadResponse($tree, true, $encoding, $privacy, $line_endings, $filename, $format);
    }
}
