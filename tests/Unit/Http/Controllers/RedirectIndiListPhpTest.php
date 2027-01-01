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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Controllers;

use Fisharebest\Webtrees\Http\Controllers\RedirectIndiListPhp;
use Fisharebest\Webtrees\Module\IndividualListModule;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RedirectIndiListPhp::class)]
class RedirectIndiListPhpTest extends AbstractListRedirectTestCase
{
    protected function controller(): string
    {
        return RedirectIndiListPhp::class;
    }

    public function testRedirect(): void
    {
        $this->assertRedirect(IndividualListModule::class, [
            'alpha'               => 'S',
            'falpha'              => 'J',
            'show'                => 'indi',
            'show_all'            => '0',
            'show_all_firstnames' => '1',
            'show_marnm'          => 'yes',
            'surname'             => 'Smith',
        ]);
    }
}
