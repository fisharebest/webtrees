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

use Fisharebest\Webtrees\Http\Controllers\EmptyClipboard;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function e;
use function view;

#[CoversClass(EmptyClipboard::class)]
class EmptyClipboardTest extends TestCase
{
    private function post(string $url): ResponseInterface
    {
        $request = self::createRequest('POST', params: ['url' => $url])
            ->withAttribute('route', new Route('/', EmptyClipboard::class));

        return Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testEmptyClipboardReturnsToRecord(): void
    {
        self::createDatabase();
        $tree   = Registry::container()->get(TreeService::class)->create('family', 'Family');
        $record = Registry::individualFactory()->make('X1', $tree);
        $html   = view('record-page-menu-clipboard', ['clipboard_facts' => [], 'record' => $record]);
        self::assertStringContainsString('name="url" value="' . e($record->url()) . '"', $html);

        Session::put('clipboard', ['1 DEAT Y']);
        $response = $this->post($record->url());

        self::assertSame([], Session::get('clipboard'));
        self::assertSame($record->url(), $response->getHeaderLine('Location'));
    }

    #[TestWith([''])]
    #[TestWith(['https://other.example/'])]
    public function testInvalidUrlLeavesClipboardIntact(string $url): void
    {
        Session::put('clipboard', ['1 DEAT Y']);
        $this->expectException(HttpBadRequestException::class);
        try {
            $this->post($url);
        } finally {
            self::assertSame(['1 DEAT Y'], Session::get('clipboard'));
        }
    }

    public function testReturnUrlUsesTheInstallationPathOfTheDispatchedRequest(): void
    {
        $request = self::createRequest('POST', params: ['url' => 'https://webtrees.test/other'])
            ->withAttribute('base_url', self::createBaseUrl('https://webtrees.test/site'))
            ->withAttribute('route', new Route('/', EmptyClipboard::class));

        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }
}
