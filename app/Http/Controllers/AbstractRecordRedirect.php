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

use Fisharebest\Webtrees\Contracts\GedcomRecordFactoryInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Exceptions\HttpGoneException;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

abstract class AbstractRecordRedirect
{
    public function __construct(
        private TreeService $tree_service,
        private Validate $validate,
    ) {
    }

    protected function redirect(
        GedcomRecordFactoryInterface $factory,
        string|null $ged,
        string $xref,
        string $parameter,
    ): ResponseInterface {
        $this->validate->xref($xref, $parameter);

        $tree   = $this->tree_service->all()->get($ged ?? Site::getPreference('DEFAULT_GEDCOM')) ?? throw new HttpGoneException();
        $record = $factory->make($xref, $tree) ?? throw new HttpGoneException();
        $url    = $record->url();

        return Registry::responseFactory()
            ->redirectUrl($url, HttpStatusCode::MovedPermanently)
            ->withHeader('Link', '<' . $url . '>; rel="canonical"');
    }
}
