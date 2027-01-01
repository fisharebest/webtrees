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

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Factories\IndividualFactory;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\RedirectTimeLinePhp;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\TimelineChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(RedirectTimeLinePhp::class)]
class RedirectTimeLinePhpTest extends AbstractChartRedirectTestCase
{
    protected function controller(): string
    {
        return RedirectTimeLinePhp::class;
    }

    /** @return array<string,array{array<mixed>}> */
    public static function invalidLists(): array
    {
        return [
            'missing first index' => [[1 => 'X123']],
            'invalid second xref' => [['X123', 'not an xref']],
        ];
    }

    /** @param array<mixed> $pids */
    #[DataProvider('invalidLists')]
    public function testInvalidList(array $pids): void
    {
        $controller = new RedirectTimeLinePhp(
            new GuestUser(),
            self::createStub(ModuleService::class),
            self::createStub(TreeService::class),
            new Validate(),
        );

        $this->expectException(HttpBadRequestException::class);

        $controller->get('tree1', $pids);
    }

    public function testRedirect(): void
    {
        $tree = self::createStub(Tree::class);
        $tree->method('name')->willReturn('tree1');

        $individual = self::createStub(Individual::class);
        $individual->method('tree')->willReturn($tree);
        $individual->method('xref')->willReturn('X123');

        $factory = $this->createMock(IndividualFactory::class);
        $factory->expects($this->once())->method('make')->with('X123', $tree)->willReturn($individual);
        Registry::individualFactory($factory);

        $module = new TimelineChartModule();
        $module->boot();
        $response = $this->redirect(['tree1' => $tree], [$module], ['pids' => ['X123', 'X456']]);

        self::assertSame(HttpStatusCode::MovedPermanently->value, $response->getStatusCode());
        self::assertSame(
            'https://webtrees.test/index.php?route=%2Ftree1%2Ftimeline-10&xrefs%5B0%5D=X123&xrefs%5B1%5D=X456',
            $response->getHeaderLine('Location'),
        );
    }
}
