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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Middleware;

use Fisharebest\Webtrees\Enums\DateType;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Enums\Weekday;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routes\ApiRoutes;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionMethod;

use function class_exists;
use function is_a;
use function method_exists;
use function response;

#[CoversClass(InvokeController::class)]
class InvokeControllerTest extends TestCase
{
    /**
     * @param array<string,mixed> $body
     * @param array<string,string> $query
     * @param array<string,string> $attributes
     */
    private function dispatchForm(array $body, array $query = [], array $attributes = []): string
    {
        $controller = new class {
            /** @param array<mixed>|null $items */
            public function post(
                string $name,
                int|null $page = 1,
                bool|null $enabled = true,
                float|null $amount = null,
                Sex|null $sex = null,
                Weekday|null $day = null,
                DateType|null $date = null,
                array|null $items = [],
            ): ResponseInterface {
                return response([$name, $page, $enabled, $amount, $sex, $day, $date, $items]);
            }
        };

        Registry::container()->set($controller::class, $controller);
        $request = self::createRequest('POST', attributes: $attributes)
            ->withParsedBody($body)
            ->withQueryParams($query)
            ->withAttribute('route', new Route('/', $controller::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        return (string) $response->getBody();
    }

    public function testContextObjectsOnlyComeFromAttributes(): void
    {
        $controller = new class {
            public function post(ModuleThemeInterface|null $theme): ResponseInterface
            {
                return response($theme === null ? 'none' : 'theme');
            }
        };

        Registry::container()->set($controller::class, $controller);
        $request = self::createRequest('POST', query: ['theme' => 'other'])
            ->withParsedBody(['theme' => new WebtreesTheme()])
            ->withAttribute('route', new Route('/', $controller::class));
        $invoker = Registry::container()->get(InvokeController::class);
        $handler = self::createStub(RequestHandlerInterface::class);

        self::assertSame('none', (string) $invoker->process($request, $handler)->getBody());
        $request = $request->withAttribute('theme', new WebtreesTheme());
        self::assertSame('theme', (string) $invoker->process($request, $handler)->getBody());

        $this->expectException(HttpBadRequestException::class);
        $invoker->process($request->withAttribute('theme', 'invalid'), $handler);
    }

    public function testEmptyValuesAreDistinctFromMissingParameters(): void
    {
        self::assertSame('["",1,true,null,null,null,null,[]]', $this->dispatchForm(['name' => '']));
        self::assertSame('[" ",null,false,null,null,null,"",[]]', $this->dispatchForm([
            'name' => ' ', 'page' => '', 'enabled' => '', 'amount' => '', 'sex' => '', 'day' => '', 'date' => '',
        ]));
        self::assertSame('["José",-2,false,150,"M",0,"ABT",{"a":["1"]}]', $this->dispatchForm([
            'name'    => 'José',
            'page'    => '-2',
            'enabled' => '0',
            'amount'  => '1.5e2',
            'sex'     => 'M',
            'day'     => '0',
            'date'    => 'ABT',
            'items'   => ['a' => ['1']],
        ]));
    }

    #[TestWith(['GET', 'unsupported type mixed for $value'])]
    #[TestWith(['POST', '$individual requires a preceding Tree parameter'])]
    public function testInvalidSignaturesAreRejectedBeforeDefaults(string $verb, string $message): void
    {
        $controller = new class {
            public function get(mixed $value = null): void
            {
            }

            public function post(Individual|null $individual = null, Tree|null $tree = null): void
            {
            }
        };

        Registry::container()->set($controller::class, $controller);
        $request = self::createRequest($verb)->withAttribute('route', new Route('/', $controller::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    #[TestWith(['name', "\xff"])]
    #[TestWith(['page', null])]
    #[TestWith(['name', ['abc']])]
    #[TestWith(['page', '01'])]
    #[TestWith(['page', '-0'])]
    #[TestWith(['page', '+2'])]
    #[TestWith(['page', '1e3'])]
    #[TestWith(['page', '9223372036854775808'])]
    #[TestWith(['enabled', 'yes'])]
    #[TestWith(['amount', ' 1'])]
    #[TestWith(['amount', "1\f"])]
    #[TestWith(['amount', '1,25'])]
    #[TestWith(['amount', '1e999'])]
    #[TestWith(['sex', 'm'])]
    #[TestWith(['day', 'abc'])]
    #[TestWith(['day', '00'])]
    #[TestWith(['day', '8'])]
    #[TestWith(['items', ''])]
    #[TestWith(['items', [['nested' => 1]]])]
    #[TestWith(['items', [["\xff" => 'value']]])]
    #[TestWith(['items', [["\xff"]]])]
    public function testInvalidValuesDoNotUseDefaultsOrNull(string $name, mixed $value): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->dispatchForm([$name => $value] + ['name' => 'Test']);
    }

    public function testInvalidBodyValueCannotFallBackToQuery(): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->dispatchForm(['name' => 'Test', 'page' => null], ['page' => '2']);
    }

    public function testMissingRequiredInputIsABadRequest(): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->dispatchForm([]);
    }

    public function testMissingTreeIsNotAnOmittedOptionalTree(): void
    {
        self::createDatabase();
        $controller = new class {
            public function get(Tree|null $tree): ResponseInterface
            {
                return response($tree?->name() ?? 'none');
            }
        };

        Registry::container()->set($controller::class, $controller);
        $request = self::createRequest()->withAttribute('route', new Route('/', $controller::class));
        $invoker = Registry::container()->get(InvokeController::class);
        $handler = self::createStub(RequestHandlerInterface::class);
        self::assertSame('none', (string) $invoker->process($request, $handler)->getBody());

        $this->expectException(HttpNotFoundException::class);
        $invoker->process($request->withQueryParams(['tree' => 'missing']), $handler);
    }

    /** @param class-string<HttpBadRequestException|HttpNotFoundException> $exception */
    #[TestWith(['bad xref', HttpBadRequestException::class])]
    #[TestWith(['I999', HttpNotFoundException::class])]
    public function testOptionalRecordsRejectInvalidOrUnknownIdentifiers(string $xref, string $exception): void
    {
        self::createDatabase();
        $controller = new class {
            public function get(Tree $tree, Individual|null $individual): ResponseInterface
            {
                return response($individual?->xref() ?? 'none');
            }
        };

        Registry::container()->set($controller::class, $controller);
        $request = self::createRequest(attributes: ['tree' => self::createStub(Tree::class)])
            ->withAttribute('route', new Route('/', $controller::class));
        $invoker = Registry::container()->get(InvokeController::class);
        $handler = self::createStub(RequestHandlerInterface::class);
        self::assertSame('none', (string) $invoker->process($request->withQueryParams(['individual' => '']), $handler)->getBody());

        $this->expectException($exception);
        $invoker->process($request->withQueryParams(['individual' => $xref]), $handler);
    }

    public function testParameterSourcePrecedence(): void
    {
        self::assertSame('["route",2,true,3,null,null,null,[]]', $this->dispatchForm(
            ['name' => 'body', 'page' => '2', 'enabled' => 'on'],
            ['name' => 'query', 'page' => '1', 'amount' => '3'],
            ['name' => 'route'],
        ));
    }

    public function testRegisteredControllerSignatures(): void
    {
        self::createDatabase();
        $routes = Registry::routeFactory()->routeMap();
        (new ApiRoutes())->load($routes);
        (new ModuleService())->bootModules(new WebtreesTheme());

        $container = Registry::container();
        $invoker   = $container->get(InvokeController::class);

        foreach ($routes->all() as $route) {
            if (!$route->isDispatchable($container)) {
                continue;
            }

            $controller = class_exists($route->controller) ? $route->controller : $container->get($route->controller);
            if (is_a($controller, RequestHandlerInterface::class, true)) {
                continue;
            }

            foreach (['get', 'post', 'put', 'patch', 'delete'] as $verb) {
                if (method_exists($controller, $verb)) {
                    $method = new ReflectionMethod($controller, $verb);
                    self::assertCount($method->getNumberOfParameters(), $invoker->controllerParameters($method));
                }
            }
        }
    }
}
