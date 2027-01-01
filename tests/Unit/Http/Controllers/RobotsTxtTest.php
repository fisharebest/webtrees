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

use Fisharebest\Webtrees\Http\Controllers\RobotsTxt;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(RobotsTxt::class)]
class RobotsTxtTest extends TestCase
{
    public function testUsesInstallationPathFromRequestAttribute(): void
    {
        self::createDatabase();
        Registry::container()->get(TreeService::class)->create('family', 'Family');
        $request = self::createRequest(query: ['base_url' => 'https://other.example/ignored'])
            ->withAttribute('base_url', self::createBaseUrl('https://webtrees.test/site'))
            ->withAttribute('route', new Route('/', RobotsTxt::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        self::assertSame('text/plain', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('Disallow: /site/admin', (string) $response->getBody());
        self::assertStringContainsString('Disallow: /site/tree/family/search', (string) $response->getBody());
    }
}
