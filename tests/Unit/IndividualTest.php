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

namespace Fisharebest\Webtrees\Tests\Unit;

use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

use function strip_tags;

#[CoversClass(Individual::class)]
class IndividualTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(Individual::class));
    }

    #[TestWith(['zh-Hans', '/张/', '张…', '@P.N. 张'])]
    #[TestWith(['en-US', '/张/', '张…', '@P.N. 张'])]
    #[TestWith(['zh-Hans', '/Zhang/', 'Zhang …', '@P.N. Zhang'])]
    #[TestWith(['en-US', '/Zhang/', '… Zhang', '@P.N. Zhang'])]
    #[TestWith(['hu', '/Nagy/', 'Nagy …', '@P.N. Nagy'])]
    #[TestWith(['zh-Hans', 'San /Zhang/', 'San Zhang', 'San Zhang'])]
    #[TestWith(['en-US', '/张/三', '张三', '张三'])]
    public function testNameDisplayAndIndex(string $language, string $name, string $display, string $indexed): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('names', 'Names');
        I18N::init($language);

        $individual = new Individual('I1', "0 @I1@ INDI\n1 NAME " . $name . "\n1 DEAT Y", null, $tree);
        $primary = $individual->getAllNames()[0];

        self::assertSame($display, strip_tags($primary['full']));
        self::assertSame($indexed, $primary['fullNN']);
    }
}
