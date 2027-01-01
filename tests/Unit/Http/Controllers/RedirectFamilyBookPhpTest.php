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

use Fisharebest\Webtrees\Http\Controllers\RedirectFamilyBookPhp;
use Fisharebest\Webtrees\Module\FamilyBookChartModule;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RedirectFamilyBookPhp::class)]
class RedirectFamilyBookPhpTest extends AbstractChartRedirectTestCase
{
    protected function controller(): string
    {
        return RedirectFamilyBookPhp::class;
    }

    public function testRedirect(): void
    {
        $this->assertRedirect(
            FamilyBookChartModule::class,
            ['rootid' => 'X123', 'generations' => '3', 'descent' => '6'],
            ['book_size' => '3', 'generations' => '6'],
            'X123',
        );
    }
}
