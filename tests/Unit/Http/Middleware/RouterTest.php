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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\AddNewFact;
use Fisharebest\Webtrees\Http\Controllers\CreateLocation;
use Fisharebest\Webtrees\Http\Controllers\LinkMediaToRecordAction;
use Fisharebest\Webtrees\Http\Controllers\LinkSpouseToIndividual;
use Fisharebest\Webtrees\Http\Controllers\PendingChangesAcceptChange;
use Fisharebest\Webtrees\Http\Controllers\PendingChangesAcceptRecord;
use Fisharebest\Webtrees\Http\Controllers\PendingChangesRejectChange;
use Fisharebest\Webtrees\Http\Controllers\PendingChangesRejectRecord;
use Fisharebest\Webtrees\Http\Controllers\ReorderNames;
use Fisharebest\Webtrees\Http\Controllers\SelectNewFact;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\Middleware\Router;
use Fisharebest\Webtrees\Http\Routing\ParameterResolverInterface;
use Fisharebest\Webtrees\Http\Routing\RouteCollection;
use Fisharebest\Webtrees\Http\Routing\TreeParameterResolver;
use Fisharebest\Webtrees\Http\Routing\UrlGenerator;
use Fisharebest\Webtrees\Module\CompactTreeChartModule;
use Fisharebest\Webtrees\Module\RelationshipsChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function route;

#[CoversClass(Router::class)]
class RouterTest extends TestCase
{
    public function testChartFormUsesTheMatchedTreeAndSubmittedIndividual(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('example', 'Example');
        $import->importRecord("0 @I1@ INDI\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 DEAT Y", $tree, true);

        Registry::container()->get(CompactTreeChartModule::class)->boot();
        Registry::container()->get(RelationshipsChartModule::class)->boot();
        $routes = Registry::routeFactory()->routeMap();
        Registry::container()->set(UrlGenerator::class, new UrlGenerator($routes, '', Registry::container()->get(ParameterResolverInterface::class)));
        $modules = self::createStub(ModuleService::class);
        $modules->method('findByInterface')->willReturn(new Collection());
        $router  = new Router($modules, $routes, new TreeParameterResolver($trees));
        $handler = self::createStub(RequestHandlerInterface::class);

        Session::put('CSRF_TOKEN', 'test');
        $request = self::createRequest(
            method: 'POST',
            query: ['new_individual' => 'I1'],
            params: ['tree' => 'other', 'new_individual' => 'I2', '_csrf' => 'test'],
            attributes: ['route_path' => '/tree/example/compact/I1', 'rewrite_urls' => '1'],
        );

        $response = $router->process($request, $handler);
        self::assertSame('https://webtrees.test/tree/example/compact/I2', $response->getHeaderLine('Location'));

        $relationships = $request->withAttribute('route_path', '/tree/example/relationships-1-99/I1/I2')->withParsedBody([
            'new_individual1' => 'I2',
            'new_individual2' => 'I1',
            'new_ancestors'   => '0',
            '_csrf'           => 'test',
        ]);
        $response = $router->process($relationships, $handler);
        self::assertSame('https://webtrees.test/tree/example/relationships-0-99/I2/I1', $response->getHeaderLine('Location'));

        $this->expectException(HttpNotFoundException::class);
        $router->process($request->withAttribute('route_path', '/tree/missing/compact/I1')->withParsedBody([
            'tree' => 'example', 'new_individual' => 'I2', '_csrf' => 'test',
        ]), $handler);
    }

    /** @param array<string,mixed> $body */
    #[TestWith([CreateLocation::class, 'create-location', ['location_name' => ''], 'location_name'])]
    #[TestWith([ReorderNames::class, 'reorder-names/I1', ['order' => ['name' => '1']], 'order'])]
    public function testInvalidFormValuesAreRejected(string $controller, string $path, array $body, string $parameter): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('example', 'Example');
        $import->importRecord("0 @I1@ INDI\n1 DEAT Y", $tree, true);

        $modules = self::createStub(ModuleService::class);
        $modules->method('findByInterface')->willReturn(new Collection());
        $routes = new RouteCollection();
        $routes->add(Registry::routeFactory()->routeMap()->get($controller)->url, $controller);
        $router = new Router($modules, $routes, new TreeParameterResolver($trees));
        Session::put('CSRF_TOKEN', 'test');
        $request = self::createRequest('POST', params: $body + ['_csrf' => 'test'], attributes: ['route_path' => '/tree/example/' . $path]);

        $this->expectException(HttpBadRequestException::class);
        $this->expectExceptionMessage('The parameter “' . $parameter . '” is invalid.');
        $router->process($request, self::createStub(RequestHandlerInterface::class));
    }

    #[TestWith([SelectNewFact::class, 'add-fact/I2', 'This individual is private.'])]
    #[TestWith([LinkMediaToRecordAction::class, 'link-media-to-record/M1', 'This individual is private.', 'POST'])]
    #[TestWith([LinkSpouseToIndividual::class, 'link-spouse-to-individual/I1', 'This individual is private.', 'POST'])]
    #[TestWith([CompactTreeChartModule::class, 'compact/I2', 'This individual is private.'])]
    #[TestWith([RelationshipsChartModule::class, 'relationships-1-0/I1/I2', 'This individual is private.'])]
    #[TestWith([PendingChangesAcceptChange::class, 'accept/I2/1', 'This individual is private.', 'POST'])]
    #[TestWith([PendingChangesAcceptRecord::class, 'accept/I2', 'This individual is private.', 'POST'])]
    #[TestWith([PendingChangesRejectChange::class, 'reject/I2/1', 'This individual is private.', 'POST'])]
    #[TestWith([PendingChangesRejectRecord::class, 'reject/I2', 'This individual is private.', 'POST'])]
    public function testPrivateRecordsAreNotResolved(string $controller, string $path, string $message, string $method = 'GET'): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('example', 'Example');
        $tree->setPreference('SHOW_PRIVATE_RELATIONSHIPS', '1');
        $import->importRecord("0 @I1@ INDI\n1 DEAT Y", $tree, true);
        $import->importRecord("0 @I2@ INDI\n1 RESN privacy", $tree, true);
        $import->importRecord("0 @M1@ OBJE\n1 FILE photo.jpg", $tree, true);

        Registry::container()->get(CompactTreeChartModule::class)->boot();
        Registry::container()->get(RelationshipsChartModule::class)->boot();
        $modules = self::createStub(ModuleService::class);
        $modules->method('findByInterface')->willReturn(new Collection());
        $routes = new RouteCollection();
        $routes->add(Registry::routeFactory()->routeMap()->get($controller)->url, $controller);
        $router  = new Router($modules, $routes, new TreeParameterResolver($trees));
        $request = self::createRequest(method: $method, attributes: ['route_path' => '/tree/example/' . $path]);

        if ($method === 'POST') {
            Session::put('CSRF_TOKEN', 'test');
            $request = $request->withHeader('X-CSRF-TOKEN', 'test')->withParsedBody(['record' => 'I1', 'link' => 'I2', 'spouse' => 'I2']);
        }

        $this->expectException(HttpForbiddenException::class);
        $this->expectExceptionMessage($message);
        $router->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testRecordRouteResolvesInTheMatchedTree(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $trees  = new TreeService($import);
        $tree   = $trees->create('example', 'Example');
        $import->importRecord("0 @I1@ INDI\n1 DEAT Y", $tree, true);
        $individual = Registry::individualFactory()->make('I1', $tree);
        self::assertNotNull($individual);

        $modules = self::createStub(ModuleService::class);
        $modules->method('findByInterface')->willReturn(new Collection());
        $routes = new RouteCollection();
        $routes->add(Registry::routeFactory()->routeMap()->get(SelectNewFact::class)->url, SelectNewFact::class);
        $router  = new Router($modules, $routes, new TreeParameterResolver($trees));
        $handler = self::createStub(RequestHandlerInterface::class);
        $request = self::createRequest(query: ['fact' => 'BIRT'], attributes: ['route_path' => '/tree/example/add-fact/I1']);

        $response = $router->process($request, $handler);

        self::assertSame('I1', Registry::container()->get(ServerRequestInterface::class)->getAttribute('xref'));
        self::assertSame(route(AddNewFact::class, ['tree' => $tree, 'record' => $individual, 'fact' => 'BIRT']), $response->getHeaderLine('Location'));

        $this->expectException(HttpNotFoundException::class);
        $router->process($request->withAttribute('route_path', '/tree/example/add-fact/i1'), $handler);
    }

    public function testRouteWithoutTree(): void
    {
        $request = self::createRequest(attributes: ['route_path' => '/']);

        $controller = self::createStub(RequestHandlerInterface::class);
        $controller->method('handle')->willReturn(Registry::responseFactory()->response('ok'));
        Registry::container()->set(RequestHandlerInterface::class, $controller);

        $routes = new RouteCollection();
        $routes->add('/', RequestHandlerInterface::class);

        $module_service = self::createStub(ModuleService::class);
        $module_service->method('findByInterface')->willReturn(new Collection());
        $tree_service = self::createMock(TreeService::class);
        $tree_service->expects(self::never())->method('all');

        $router = new Router($module_service, $routes, new TreeParameterResolver($tree_service));

        self::assertSame(HttpStatusCode::OK->value, $router->process($request, $controller)->getStatusCode());
        self::assertNull(Registry::container()->get(ServerRequestInterface::class)->getAttribute('tree'));

        $tree = self::createStub(Tree::class);
        $router->process($request->withAttribute('tree', $tree), $controller);
        self::assertSame($tree, Registry::container()->get(ServerRequestInterface::class)->getAttribute('tree'));
    }

    public function testRouteWithTree(): void
    {
        $request = self::createRequest(attributes: ['route_path' => '/tree/example']);

        $controller = self::createStub(RequestHandlerInterface::class);
        $controller->method('handle')->willReturn(Registry::responseFactory()->response('ok'));
        Registry::container()->set(RequestHandlerInterface::class, $controller);

        $routes = new RouteCollection();
        $routes->add('/tree/{tree}', RequestHandlerInterface::class);

        $tree = self::createStub(Tree::class);
        $module_service = self::createStub(ModuleService::class);
        $module_service->method('findByInterface')->willReturn(new Collection());
        $tree_service = self::createStub(TreeService::class);
        $tree_service->method('all')->willReturn(new Collection(['example' => $tree]));

        $router = new Router($module_service, $routes, new TreeParameterResolver($tree_service));

        self::assertSame(HttpStatusCode::OK->value, $router->process($request, $controller)->getStatusCode());
        self::assertSame($tree, Registry::container()->get(ServerRequestInterface::class)->getAttribute('tree'));
        self::assertSame($tree, Registry::container()->get(Tree::class));
    }
}
