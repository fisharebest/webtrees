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

use Fisharebest\Webtrees\Http\Controllers\PendingChanges;
use Fisharebest\Webtrees\Http\Controllers\TreePage;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function e;
use function route;

#[CoversClass(PendingChanges::class)]
class PendingChangesTest extends TestCase
{
    private Tree $tree;

    /** @param array<string,string> $query */
    private function get(array $query = []): string
    {
        $request = self::createRequest(query: $query, attributes: ['tree' => $this->tree])
            ->withAttribute('route', new Route('/', PendingChanges::class));

        return (string) Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class))->getBody();
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        $this->tree = Registry::container()->get(TreeService::class)->create('family', 'Family');
    }

    public function testContinueLink(): void
    {
        Registry::container()->set(ModuleThemeInterface::class, self::createStub(ModuleThemeInterface::class));
        $default = route(TreePage::class, ['tree' => $this->tree]);
        $url     = 'https://webtrees.test/previous';

        self::assertStringContainsString('href="' . e($default) . '"', $this->get());
        self::assertStringContainsString('href="' . $url . '"', $this->get(['url' => $url]));
    }

    /** @param array<string,string> $query */
    #[TestWith([['n' => '0']])]
    #[TestWith([['n' => '-1']])]
    #[TestWith([['url' => 'https://other.example/']])]
    public function testInvalidFilters(array $query): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->get($query);
    }
}
