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
use Fisharebest\Webtrees\Module\PrivacyPolicy;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PrivacyPolicy::class)]
class PrivacyPolicyTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(PrivacyPolicy::class));
    }

    public function testInvalidConsentAgeLeavesExistingPolicyUnchanged(): void
    {
        self::createDatabase();
        $module = new PrivacyPolicy(new ModuleService());
        $module->setName('privacy-policy');
        DB::query(table: 'module')->insert(['module_name' => $module->name()]);
        $fields = ['jurisdiction' => 'EU', 'statements' => ['children']];
        foreach (PrivacyPolicy::allStatements() as $statement) {
            foreach ($statement['fields'] as $name) {
                $fields[$name] = '';
            }
        }

        $fields['children_age'] = '16';
        $module->postAdminAction(self::createRequest('POST', params: $fields));
        $fields['jurisdiction'] = 'FR';
        $fields['children_age'] = '12';

        $this->expectException(HttpBadRequestException::class);
        try {
            $module->postAdminAction(self::createRequest('POST', params: $fields));
        } finally {
            self::assertSame('EU', $module->getPreference('jurisdiction'));
            self::assertSame('16', $module->getPreference('children_age'));
        }
    }
}
