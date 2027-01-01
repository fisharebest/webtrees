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

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\ReportGenerate;
use Fisharebest\Webtrees\Http\Controllers\ReportSetup;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleReportInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Report\ReportDestination;
use Fisharebest\Webtrees\Report\ReportFormat;
use Fisharebest\Webtrees\Report\ReportOptions;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Webtrees;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(ReportGenerate::class)]
#[CoversClass(ReportSetup::class)]
#[CoversClass(ReportOptions::class)]
class ReportGenerateTest extends TestCase
{
    private Tree $tree;
    private GuestUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $this->tree = Registry::container()->get(TreeService::class)->create('tree1', 'Tree');
        $this->user = new GuestUser();
        Registry::container()->set(UserInterface::class, $this->user);

        $module = self::createStub(ModuleReportInterface::class);
        $module->method('accessLevel')->willReturn(AccessLevel::Public);
        $module->method('resourcesFolder')->willReturn(Webtrees::ROOT_DIR . 'tests/data/reports/');
        $module->method('xmlFilename')->willReturn('report-with-textbox-inline-text.xml');
        $module->method('title')->willReturn('Example report');

        $service = self::createStub(ModuleService::class);
        $service->method('findByName')->willReturn($module);
        Registry::container()->set(ModuleService::class, $service);
    }

    /**
     * @param class-string $controller
     * @param array<string,string|array<string>> $query
     * @param array<string,string|array<string>> $body
     */
    private function dispatch(string $controller, array $query = [], array $body = []): ResponseInterface
    {
        $request = self::createRequest($body === [] ? 'GET' : 'POST', $query, $body, attributes: [
            'tree'   => $this->tree,
            'report' => 'example',
        ])->withAttribute('route', new Route('/', $controller));

        return Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    /** @return array<string,array{array<string,string|array<string>>}> */
    public static function invalidOptions(): array
    {
        return [
            'format'             => [['format' => 'html']],
            'destination'        => [['destination' => 'print']],
            'unnamed variable'   => [['vars' => ['value']]],
            'numeric field name' => [['varnames' => ['0']]],
            'missing list item'  => [['varnames' => [1 => 'pid']]],
        ];
    }

    public function testHtmlDownload(): void
    {
        $response = $this->dispatch(ReportGenerate::class, ['format' => 'HTML', 'destination' => 'download']);

        self::assertSame('attachment; filename="example.html"', $response->getHeaderLine('Content-Disposition'));
        self::assertStringContainsString('<span class="text">Hello </span>', (string) $response->getBody());
        self::assertSame('HTML', $this->user->getPreference('default-report-format'));
        self::assertSame('download', $this->user->getPreference('default-report-destination'));
    }

    /** @param array<string,string|array<string>> $options */
    #[DataProvider('invalidOptions')]
    public function testInvalidOptions(array $options): void
    {
        $this->expectException(HttpBadRequestException::class);

        $this->dispatch(ReportGenerate::class, $options + ['format' => 'PDF', 'destination' => 'view']);
    }

    public function testInvalidSetupXref(): void
    {
        $this->expectException(HttpBadRequestException::class);

        $this->dispatch(ReportSetup::class, ['xref' => 'not an xref']);
    }

    public function testPdfView(): void
    {
        $response = $this->dispatch(ReportGenerate::class, ['format' => 'PDF', 'destination' => 'view']);

        self::assertFalse($response->hasHeader('Content-Disposition'));
        self::assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        self::assertStringStartsWith('%PDF', (string) $response->getBody());
    }

    public function testSetupRedirect(): void
    {
        $response = $this->dispatch(ReportSetup::class, body: [
            'format'      => 'HTML',
            'destination' => 'view',
            'varnames'    => ['pid', 'notes'],
            'vars'        => ['pid' => 'I1'],
        ]);

        self::assertSame(
            'https://webtrees.test/index.php?route=%2Ftree1%2Freport-run%2Fexample&destination=view&format=HTML&varnames%5B0%5D=pid&varnames%5B1%5D=notes&vars%5Bpid%5D=I1',
            $response->getHeaderLine('Location'),
        );
    }

    public function testUncheckedCheckboxes(): void
    {
        $options = new ReportOptions(ReportFormat::Html, ReportDestination::View, ['notes', 'photos'], ['notes' => 'on']);

        self::assertSame(['notes' => 'on', 'photos' => ''], $options->variables());
    }
}
