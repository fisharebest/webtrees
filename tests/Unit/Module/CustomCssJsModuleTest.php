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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Module\CustomCssJsModule;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CustomCssJsModule::class)]
class CustomCssJsModuleTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(CustomCssJsModule::class));
    }

    public function testOnlyConfiguredFieldsAreSavedFromTheForm(): void
    {
        self::createDatabase();
        $module = new CustomCssJsModule();
        $module->setName('custom-css-js');
        DB::query(table: 'module')->insert(['module_name' => $module->name()]);
        $module->setPreference('body', 'old');
        $request = self::createRequest('POST', ['body' => 'query'], [
            'body'  => '',
            'head'  => '<style>body { color: blue; }</style>',
            'extra' => 'ignored',
        ]);

        $response = $module->postAdminAction($request);

        self::assertSame($module->getConfigLink(), $response->getHeaderLine('Location'));
        self::assertSame('', $module->bodyContent());
        self::assertSame('<style>body { color: blue; }</style>', $module->getPreference('head'));
        self::assertSame('', $module->getPreference('extra'));
    }
}
