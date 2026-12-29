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

use Fisharebest\Webtrees\Factories\GedcomRecordFactory;
use Fisharebest\Webtrees\Http\Controllers\GedcomRecordPage;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ClipboardService;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(GedcomRecordPage::class)]
class GedcomRecordPageTest extends TestCase
{
    public function testIndividualSubclassRedirectsToItsOwnPage(): void
    {
        $individual = $this->createPartialMock(Individual::class, ['xref', 'canShow', 'url']);
        $individual->method('xref')->willReturn('I1');
        $individual->method('canShow')->willReturn(true);
        $individual->expects($this->once())->method('url')->willReturn('/tree/demo/individual/I1');

        $factory = self::createStub(GedcomRecordFactory::class);
        $factory->method('make')->willReturn($individual);
        Registry::gedcomRecordFactory($factory);

        $controller = new GedcomRecordPage(new ClipboardService(), new LinkedRecordService());
        $request    = self::createRequest()->withAttribute('xref', 'I1');
        $response   = $controller->get($request, self::createStub(Tree::class));

        self::assertSame('/tree/demo/individual/I1', $response->getHeaderLine('Location'));
    }
}
