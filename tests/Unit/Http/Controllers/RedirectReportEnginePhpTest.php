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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\RedirectReportEnginePhp;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpGoneException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(RedirectReportEnginePhp::class)]
class RedirectReportEnginePhpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    /** @param array<string,string|array<string>> $query */
    private function redirect(array $query = []): ResponseInterface
    {
        $tree = self::createStub(Tree::class);
        $tree
            ->method('name')
            ->willReturn('tree1');

        $tree_service = $this->createMock(TreeService::class);
        $tree_service
            ->expects($this->once())
            ->method('all')
            ->willReturn(new Collection(['tree1' => $tree]));

        Registry::container()->set(TreeService::class, $tree_service);

        $request = self::createRequest(query: $query + ['ged' => 'tree1', 'action' => 'run', 'report' => 'foo/report.xml'])
            ->withAttribute('route', new Route('/', RedirectReportEnginePhp::class));

        return Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testInvalidVariableNames(): void
    {
        $this->expectException(HttpBadRequestException::class);

        $this->redirect(['varnames' => ['key' => 'pid']]);
    }

    public function testNoSuchTree(): void
    {
        $this->expectException(HttpGoneException::class);

        $this->redirect(['ged' => 'missing']);
    }

    public function testRedirect(): void
    {
        $response = $this->redirect();

        self::assertSame(HttpStatusCode::MovedPermanently->value, $response->getStatusCode());
        self::assertSame(
            'https://webtrees.test/index.php?route=%2Ftree1%2Freport-run%2Ffoo&destination=view&format=PDF',
            $response->getHeaderLine('Location'),
        );
    }

    public function testReportOptions(): void
    {
        $response = $this->redirect([
            'destination' => 'download',
            'format'      => 'HTML',
            'varnames'    => ['pid', 'show'],
            'vars'        => ['pid' => 'I1'],
        ]);

        self::assertSame(
            'https://webtrees.test/index.php?route=%2Ftree1%2Freport-run%2Ffoo&destination=download&format=HTML&varnames%5B0%5D=pid&varnames%5B1%5D=show&vars%5Bpid%5D=I1',
            $response->getHeaderLine('Location'),
        );
    }
}
