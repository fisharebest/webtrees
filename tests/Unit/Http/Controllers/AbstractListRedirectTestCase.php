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
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\AbstractListRedirect;
use Fisharebest\Webtrees\Http\Exceptions\HttpGoneException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleListInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

abstract class AbstractListRedirectTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    /**
     * @param class-string<ModuleListInterface> $module_class
     * @param array<string,string> $filters
     */
    protected function assertRedirect(string $module_class, array $filters = []): void
    {
        $tree   = self::createStub(Tree::class);
        $module = $this->createMock($module_class);
        $module->expects($this->once())
            ->method('listUrl')
            ->with($tree, $filters)
            ->willReturn('https://www.example.com');

        $response = $this->redirect(['tree1' => $tree], [$module], $filters);

        self::assertSame(HttpStatusCode::MovedPermanently->value, $response->getStatusCode());
        self::assertSame('https://www.example.com', $response->getHeaderLine('Location'));
        self::assertSame('<https://www.example.com>; rel="canonical"', $response->getHeaderLine('Link'));
    }

    /** @return class-string<AbstractListRedirect> */
    abstract protected function controller(): string;

    /**
     * @param array<string,Tree> $trees
     * @param list<ModuleListInterface> $modules
     * @param array<string,string> $filters
     */
    private function redirect(array $trees, array $modules, array $filters = []): ResponseInterface
    {
        $user = new GuestUser();

        $tree_service = $this->createMock(TreeService::class);
        $tree_service->expects($this->once())->method('all')->willReturn(new Collection($trees));

        $module_service = $this->createMock(ModuleService::class);
        if (isset($trees['tree1'])) {
            $module_service->expects($this->once())
                ->method('findByComponent')
                ->with(ModuleListInterface::class, $trees['tree1'], $user)
                ->willReturn(new Collection($modules));
        } else {
            $module_service->expects($this->never())->method('findByComponent');
        }

        Registry::container()->set(UserInterface::class, $user);
        Registry::container()->set(TreeService::class, $tree_service);
        Registry::container()->set(ModuleService::class, $module_service);

        $request = self::createRequest(query: ['ged' => 'tree1'] + $filters)
            ->withAttribute('route', new Route('/', $this->controller()));

        return Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testModuleDisabled(): void
    {
        $this->expectException(HttpGoneException::class);

        $this->redirect(['tree1' => self::createStub(Tree::class)], [self::createStub(ModuleListInterface::class)]);
    }

    public function testNoSuchTree(): void
    {
        $this->expectException(HttpGoneException::class);

        $this->redirect([], []);
    }
}
