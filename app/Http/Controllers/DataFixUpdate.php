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
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Module\ModuleDataFixInterface;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function response;

final class DataFixUpdate
{
    public function __construct(
        private ModuleService $module_service,
    ) {
    }

    public function post(ServerRequestInterface $request, Tree $tree, string $data_fix, GedcomRecord $xref): ResponseInterface
    {
        $module = $this->module_service->findByName($data_fix);

        if (!$module instanceof ModuleDataFixInterface) {
            throw new HttpNotFoundException();
        }

        Auth::checkEditAccess($xref);
        $params = ['xref' => $xref->xref()] + (new RequestQuery($request))->all();

        if (!$xref->isPendingDeletion() && $module->doesRecordNeedUpdate($xref, $params)) {
            $module->updateRecord($xref, $params);
        }

        return response();
    }
}
