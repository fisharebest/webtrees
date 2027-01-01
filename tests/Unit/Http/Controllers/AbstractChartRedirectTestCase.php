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
use Fisharebest\Webtrees\Factories\IndividualFactory;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\AbstractChartRedirect;
use Fisharebest\Webtrees\Http\Exceptions\HttpGoneException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

abstract class AbstractChartRedirectTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    /**
     * @param class-string<ModuleChartInterface> $module_class
     * @param array<string,string> $query
     * @param array<string,bool|int|string> $parameters
     */
    protected function assertRedirect(
        string $module_class,
        array $query,
        array $parameters,
        string $xref = '',
    ): void {
        $tree       = $this->createMock(Tree::class);
        $individual = self::createStub(Individual::class);
        $factory    = $this->createMock(IndividualFactory::class);
        Registry::individualFactory($factory);

        if ($xref === '') {
            $factory->expects($this->never())->method('make');
            $tree->expects($this->once())->method('significantIndividual')->willReturn($individual);
        } else {
            $factory->expects($this->once())->method('make')->with($xref, $tree)->willReturn($individual);
            $tree->expects($this->never())->method('significantIndividual');
        }

        $module = $this->createMock($module_class);
        $module->expects($this->once())
            ->method('chartUrl')
            ->with($individual, $parameters)
            ->willReturn('https://www.example.com');

        $response = $this->redirect(['tree1' => $tree], [$module], $query);

        self::assertSame(HttpStatusCode::MovedPermanently->value, $response->getStatusCode());
        self::assertSame('https://www.example.com', $response->getHeaderLine('Location'));
        self::assertSame('<https://www.example.com>; rel="canonical"', $response->getHeaderLine('Link'));
    }

    /** @return class-string<AbstractChartRedirect> */
    abstract protected function controller(): string;

    /**
     * @param array<string,Tree> $trees
     * @param list<ModuleChartInterface> $modules
     * @param array<string,string|array<string>> $query
     */
    protected function redirect(array $trees, array $modules, array $query = []): ResponseInterface
    {
        $user = new GuestUser();

        $tree_service = $this->createMock(TreeService::class);
        $tree_service->expects($this->once())->method('all')->willReturn(new Collection($trees));

        $module_service = $this->createMock(ModuleService::class);
        if (isset($trees['tree1'])) {
            $module_service->expects($this->once())
                ->method('findByComponent')
                ->with(ModuleChartInterface::class, $trees['tree1'], $user)
                ->willReturn(new Collection($modules));
        } else {
            $module_service->expects($this->never())->method('findByComponent');
        }

        Registry::container()->set(UserInterface::class, $user);
        Registry::container()->set(TreeService::class, $tree_service);
        Registry::container()->set(ModuleService::class, $module_service);

        $request = self::createRequest(query: ['ged' => 'tree1'] + $query)
            ->withAttribute('route', new Route('/', $this->controller()));

        return Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testModuleDisabled(): void
    {
        $this->expectException(HttpGoneException::class);

        $this->redirect(['tree1' => self::createStub(Tree::class)], [self::createStub(ModuleChartInterface::class)]);
    }

    public function testNoSuchTree(): void
    {
        $this->expectException(HttpGoneException::class);

        $this->redirect([], []);
    }
}
