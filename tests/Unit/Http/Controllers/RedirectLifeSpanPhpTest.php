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

use Fisharebest\Webtrees\Http\Controllers\RedirectLifeSpanPhp;
use Fisharebest\Webtrees\Module\LifespansChartModule;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RedirectLifeSpanPhp::class)]
class RedirectLifeSpanPhpTest extends AbstractChartRedirectTestCase
{
    protected function controller(): string
    {
        return RedirectLifeSpanPhp::class;
    }

    public function testRedirect(): void
    {
        $this->assertRedirect(
            LifespansChartModule::class,
            ['rootid' => 'X123'],
            [],
        );
    }
}
