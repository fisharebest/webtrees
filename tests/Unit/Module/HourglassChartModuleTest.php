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

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\HourglassChartModule;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

use function class_exists;

#[CoversClass(HourglassChartModule::class)]
class HourglassChartModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(HourglassChartModule::class));
    }

    public function testDescendantsRejectsInvalidSpousesOption(): void
    {
        $request = self::createRequest(query: ['xref' => 'I1', 'spouses' => 'invalid'], attributes: ['tree' => self::createStub(Tree::class)]);

        $this->expectException(HttpBadRequestException::class);
        (new HourglassChartModule())->getDescendantsAction($request);
    }
}
