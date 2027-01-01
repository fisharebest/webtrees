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
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Tests\Unit\Http;

use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(LocalUrl::class)]
class LocalUrlTest extends TestCase
{
    /**
     * @return array<string,array{string,string,bool}>
     */
    public static function localUrls(): array
    {
        return [
            'same URL'                => ['https://example.com/wt', 'https://example.com/wt', false],
            'child path'              => ['https://example.com/wt', 'https://example.com/wt/page', true],
            'path segment prefix'     => ['https://example.com/app', 'https://example.com/application', false],
            'child path segment'      => ['https://example.com/app', 'https://example.com/app/page', true],
            'child trailing slash'    => ['https://example.com/app', 'https://example.com/app/', true],
            'same bare origin'        => ['https://example.com', 'https://example.com', true],
            'root trailing slash'     => ['https://example.com', 'https://example.com/', true],
            'repeated child slashes'  => ['https://example.com/app', 'https://example.com/app//page', true],
            'query and fragment'      => ['https://example.com/wt', 'https://example.com/wt/page?page=1#top', true],
            'query without slash'     => ['https://example.com/wt', 'https://example.com/wt?page=1#top', false],
            'path only in query'      => ['https://example.com/wt', 'https://example.com/other?next=/wt', false],
            'case-insensitive origin' => ['https://example.com/wt', 'HTTPS://EXAMPLE.COM/wt/page', true],
            'explicit default port'   => ['https://example.com/wt', 'https://example.com:443/wt/page', true],
            'implicit default port'   => ['http://example.com:80/wt', 'http://example.com/wt/page', true],
            'same custom port'        => ['https://example.com:8443/wt', 'https://example.com:8443/wt/page', true],
            'root base path'          => ['https://example.com', 'https://example.com/page', true],
            'normalized child path'   => ['https://example.com/wt', 'https://example.com/wt/child/../page', true],
            'normalized base path'    => ['https://example.com/old/../wt', 'https://example.com/wt/page', true],
            'IPv6 host'               => ['https://[::1]/wt', 'https://[::1]/wt/page', true],
            'different scheme'        => ['https://example.com/wt', 'http://example.com/wt/page', false],
            'different host'          => ['https://example.com/wt', 'https://other.example/wt/page', false],
            'host prefix'             => ['https://example.com', 'https://example.com.evil.test/page', false],
            'userinfo host confusion' => ['https://example.com', 'https://example.com@evil.test/page', false],
            'different port'          => ['https://example.com/wt', 'https://example.com:8443/wt/page', false],
            'missing custom port'     => ['https://example.com:8443/wt', 'https://example.com/wt/page', false],
            'different path'          => ['https://example.com/wt', 'https://example.com/other', false],
            'case-sensitive path'     => ['https://example.com/wt', 'https://example.com/WT/page', false],
            'different path prefix'   => ['https://example.com/wt', 'https://example.com/wtrees', false],
            'parent traversal'        => ['https://example.com/wt', 'https://example.com/wt/../other', false],
            'encoded traversal'       => ['https://example.com/wt', 'https://example.com/wt/%2e%2e/other', false],
            'backslash traversal'     => ['https://example.com/wt', 'https://example.com/wt/..\\other', false],
            'empty URL'               => ['https://example.com/wt', '', false],
            'malformed URL'           => ['https://example.com/wt', 'https://[invalid/wt', false],
            'invalid port'            => ['https://example.com/wt', 'https://example.com:99999/wt', false],
            'relative path'           => ['https://example.com/wt', '/wt/page', false],
            'scheme-relative URL'     => ['https://example.com/wt', '//example.com/wt/page', false],
        ];
    }

    #[DataProvider('localUrls')]
    public function testTryFrom(string $base_url, string $url, bool $expected): void
    {
        $local_url = LocalUrl::tryFrom($url, self::createBaseUrl($base_url));

        self::assertSame($expected ? $url : null, $local_url?->value);
    }
}
