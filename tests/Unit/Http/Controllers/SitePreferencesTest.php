<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2027 webtrees development team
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

use Fisharebest\Webtrees\Http\Controllers\SitePreferences;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SitePreferences::class)]
class SitePreferencesTest extends TestCase
{
    public function testDefaultThemeIsSelectedByModuleName(): void
    {
        self::createDatabase();
        Site::setPreference('THEME_DIR', 'fab');

        $controller = new SitePreferences(new ModuleService());
        $html       = (string) $controller->get()->getBody();

        self::assertStringContainsString('<option value="fab" selected="selected">', $html);
        self::assertStringContainsString('<option value="webtrees">', $html);
    }
}
