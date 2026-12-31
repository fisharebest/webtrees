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

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Webtrees\Services\DataFixService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DataFixService::class)]
class DataFixServiceTest extends TestCase
{
    public function testGedcomDiffEscapesAndFormatsEachAction(): void
    {
        $html = (new DataFixService())->gedcomDiff(
            self::createStub(Tree::class),
            "1 NOTE A & B\n2 CONT <old>",
            "1 NOTE A & B\n2 CONT <new>",
        );

        self::assertSame(
            '<pre class="gedcom-data">1 NOTE A &amp; B<br><del>2 CONT &lt;old&gt;</del><br><ins>2 CONT &lt;new&gt;</ins><br></pre>',
            $html,
        );
    }
}
