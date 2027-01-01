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
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\StatcounterModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ServerRequestInterface;

#[CoversClass(StatcounterModule::class)]
class StatcounterModuleTest extends TestCase
{
    private function createModule(): StatcounterModule
    {
        self::createDatabase();
        $module = new StatcounterModule();
        $module->setName('statcounter');
        DB::query(table: 'module')->insert(['module_name' => $module->name()]);

        return $module;
    }

    public function testClass(): void
    {
        self::assertTrue(class_exists(StatcounterModule::class));
    }

    public function testDoNotTrackSuppressesConsentAndTracking(): void
    {
        $module  = $this->createModule();
        $request = self::createRequest('POST', params: [
            'STATCOUNTER_PROJECT_ID'  => 'project',
            'STATCOUNTER_SECURITY_ID' => 'test',
        ]);
        $module->postAdminAction($request);
        self::assertTrue($module->analyticsNeedsConsent());

        $request = $request->withHeader('DNT', '1');
        Registry::container()->set(ServerRequestInterface::class, $request);
        self::assertFalse($module->analyticsNeedsConsent());

        $request = $request->withCookieParams(['analytics_consent_statcounter' => '1']);
        Registry::container()->set(ServerRequestInterface::class, $request);
        self::assertFalse($module->analyticsCanShow());

        Registry::container()->set(ServerRequestInterface::class, $request->withoutHeader('DNT'));
        self::assertTrue($module->analyticsCanShow());
    }

    public function testInvalidSecondParameterDoesNotChangeTheFirst(): void
    {
        $module = $this->createModule();
        $module->setPreference('STATCOUNTER_PROJECT_ID', 'original');
        $request = self::createRequest('POST', params: [
            'STATCOUNTER_PROJECT_ID'  => 'changed',
            'STATCOUNTER_SECURITY_ID' => [],
        ]);

        $this->expectException(HttpBadRequestException::class);
        try {
            $module->postAdminAction($request);
        } finally {
            self::assertSame('original', $module->getPreference('STATCOUNTER_PROJECT_ID'));
        }
    }
}
