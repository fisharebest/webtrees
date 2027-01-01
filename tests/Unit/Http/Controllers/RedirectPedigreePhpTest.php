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

use Fisharebest\Webtrees\Http\Controllers\RedirectPedigreePhp;
use Fisharebest\Webtrees\Module\PedigreeChartModule;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RedirectPedigreePhp::class)]
class RedirectPedigreePhpTest extends AbstractChartRedirectTestCase
{
    protected function controller(): string
    {
        return RedirectPedigreePhp::class;
    }

    public function testDownwardPedigreeWithoutRoot(): void
    {
        $this->assertRedirect(
            PedigreeChartModule::class,
            ['orientation' => '3'],
            ['generations' => '4', 'style' => 'down'],
        );
    }

    public function testRedirect(): void
    {
        $this->assertRedirect(
            PedigreeChartModule::class,
            ['rootid' => 'X123', 'orientation' => '2'],
            ['generations' => '4', 'style' => 'up'],
            'X123',
        );
    }
}
