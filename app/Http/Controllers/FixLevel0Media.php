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

use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function response;

final class FixLevel0Media
{
    use ViewResponseTrait;

    public function get(): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse('admin/fix-level-0-media', [
            'title' => I18N::translate('Link media objects to facts and events'),
        ]);
    }

    public function post(Tree $tree, Individual $individual, Media $media, string $fact_id): ResponseInterface
    {
        foreach ($individual->facts() as $fact) {
            if ($fact->id() !== $fact_id) {
                continue;
            }

            $individual->updateFact($fact_id, $fact->gedcom() . "\n2 OBJE @" . $media->xref() . '@', false);

            foreach ($individual->facts(['OBJE']) as $link) {
                if ($link->target() === $media) {
                    $individual->deleteFact($link->id(), false);
                }
            }

            break;
        }

        return response();
    }
}
