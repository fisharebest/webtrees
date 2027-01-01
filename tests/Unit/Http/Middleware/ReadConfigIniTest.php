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

use Fisharebest\Webtrees\Http\BaseUrlFactory;
use Fisharebest\Webtrees\Http\Middleware\ReadConfigIni;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Webtrees;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function file_exists;
use function file_put_contents;
use function unlink;

#[CoversClass(BaseUrlFactory::class)]
#[CoversClass(ReadConfigIni::class)]
class ReadConfigIniTest extends TestCase
{
    #[TestWith(['/webtrees'])]
    #[TestWith(['ftp://example.com'])]
    #[TestWith(['https://user@example.com'])]
    #[TestWith(['https://example.com/webtrees/'])]
    #[TestWith(['https://example.com?query'])]
    #[TestWith(['https://example.com#fragment'])]
    #[TestWith(["https://example.com/\xFF"])]
    public function testInvalidBaseUrlThrowsException(string $base_url): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::createBaseUrl($base_url);
    }

    public function testMissingBaseUrlThrowsException(): void
    {
        $request    = self::createRequest();
        $handler    = self::createStub(RequestHandlerInterface::class);
        $middleware = Registry::container()->get(ReadConfigIni::class);

        if (file_exists(Webtrees::CONFIG_FILE)) {
            self::markTestSkipped('This test would overwrite data/config.ini.php');
        }

        file_put_contents(Webtrees::CONFIG_FILE, 'dbtype="sqlite"');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('data/config.ini.php does not define base_url');

        try {
            $middleware->process($request, $handler);
        } finally {
            unlink(Webtrees::CONFIG_FILE);
        }
    }
}
