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

namespace Fisharebest\Webtrees\Tests\Unit;

use Aura\Router\Route;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ServerRequestInterface;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;

#[CoversClass(Validator::class)]
class ValidatorTest extends TestCase
{
    public function testAttributes(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getAttributes')
            ->willReturn(['param' => 'test']);

        self::assertSame('test', Validator::attributes($request)->string('param'));
    }

    public function testParsedBody(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getParsedBody')
            ->willReturn(['param' => 'test']);

        self::assertSame('test', Validator::parsedBody($request)->string('param'));
    }

    public function testQueryParams(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['param' => 'test']);

        self::assertSame('test', Validator::queryParams($request)->string('param'));
    }

    public function testServerParams(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getServerParams')
            ->willReturn(['param' => 'test']);

        self::assertSame('test', Validator::serverParams($request)->string('param'));
    }

    public function testNonUTF8QueryParameterName(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(["\xFF" => 'test']);

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request);
    }

    public function testNonUTF8QueryParameterValue(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['test' => "\xFF"]);

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request);
    }

    public function testRequiredArrayParameter(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['param' => ['test'], 'invalid' => 'not_array']);

        self::assertSame(['test'], Validator::queryParams($request)->array('param'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->array('invalid');
    }

    public function testRequiredBooleanParameter(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn([
                'a'    => '1',
                'b'    => 'on',
                'c'    => true,
                'd' => '0',
                'e' => '',
                'f' => false,
            ]);

        self::assertTrue(Validator::queryParams($request)->boolean('a'));
        self::assertTrue(Validator::queryParams($request)->boolean('b'));
        self::assertTrue(Validator::queryParams($request)->boolean('c'));
        self::assertFalse(Validator::queryParams($request)->boolean('d'));
        self::assertFalse(Validator::queryParams($request)->boolean('e'));
        self::assertFalse(Validator::queryParams($request)->boolean('f'));
        self::assertFalse(Validator::queryParams($request)->boolean('g', false));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->boolean('h');
    }

    public function testRequiredIntegerParameter(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn([
                'int_type_positive'    => 42,
                'int_type_negative'    => -42,
                'string_type_positive' => '42',
                'string_type_negative' => '-42',
                'invalid'              => 'not_int',
            ]);

        self::assertSame(42, Validator::queryParams($request)->integer('int_type_positive'));
        self::assertSame(-42, Validator::queryParams($request)->integer('int_type_negative'));
        self::assertSame(42, Validator::queryParams($request)->integer('string_type_positive'));
        self::assertSame(-42, Validator::queryParams($request)->integer('string_type_negative'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->integer('invalid');
    }

    public function testRequiredRouteParameter(): void
    {
        $route = self::createStub(Route::class);

        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn([
                'valid-route' => $route,
                'not-route'   => '',
            ]);

        self::assertSame($route, Validator::queryParams($request)->route('valid-route'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->route('not-route');
    }

    public function testRequiredStringParameter(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['param' => 'test', 'invalid' => ['not_string']]);

        self::assertSame('test', Validator::queryParams($request)->string('param'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->string('invalid');
    }

    public function testRequiredTreeParameter(): void
    {
        $tree = self::createStub(Tree::class);

        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn([
                'valid-tree' => $tree,
                'not-tree'   => '',
            ]);

        self::assertSame($tree, Validator::queryParams($request)->tree('valid-tree'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->tree('no-tree');
    }

    public function testOptionalTreeParameter(): void
    {
        $tree = self::createStub(Tree::class);

        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn([
                'valid-tree' => $tree,
                'not-tree'   => '',
            ]);

        self::assertSame($tree, Validator::queryParams($request)->treeOptional('valid-tree'));
        self::assertNull(Validator::queryParams($request)->treeOptional('missing-tree'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->treeOptional('not-tree');
    }

    public function testRequiredUserParameter(): void
    {
        $user = self::createStub(UserInterface::class);

        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn([
                'valid-user' => $user,
                'not-user'   => '',
            ]);

        self::assertSame($user, Validator::queryParams($request)->user('valid-user'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->user('not-user');
    }

    public function testIsBetweenParameter(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['param' => '42', 'invalid' => '10', 'wrongtype' => 'not_integer']);

        self::assertSame(42, Validator::queryParams($request)->isBetween(40, 45)->integer('param'));
        self::assertSame(42, Validator::queryParams($request)->isBetween(40, 45)->integer('invalid', 42));
        self::assertSame(42, Validator::queryParams($request)->isBetween(40, 45)->integer('wrongtype', 42));
    }

    public function testIsInArray(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['param' => 'foo']);

        self::assertSame('foo', Validator::queryParams($request)->isInArray(['foo', 'bar'])->string('param'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isInArray(['baz'])->string('param');
    }

    public function testIsInArrayKeys(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['param' => 'foo']);

        self::assertSame('foo', Validator::queryParams($request)->isInArrayKeys(['foo' => 1, 'bar' => 2])->string('param'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isInArrayKeys(['baz' => 3])->string('param');
    }

    public function testIsNotEmpty(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['empty' => '', 'not-empty' => 'foo']);

        self::assertSame('foo', Validator::queryParams($request)->isNotEmpty()->string('not-empty'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isNotEmpty()->string('empty');
    }

    public function testIsTagParameter(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['valid' => 'BIRT', 'invalid' => '@X1@']);

        self::assertSame('BIRT', Validator::queryParams($request)->isTag()->string('valid'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isTag()->string('invalid');
    }

    public function testIsXrefParameter(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['valid' => 'X1', 'invalid' => '@X1@', 'valid-array' => ['X1'], 'invalid-array' => ['@X1@']]);

        self::assertSame('X1', Validator::queryParams($request)->isXref()->string('valid'));
        self::assertSame(['X1'], Validator::queryParams($request)->isXref()->array('valid-array'));
        self::assertSame([], Validator::queryParams($request)->isXref()->array('invalid-array'));

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isXref()->string('invalid');
    }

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
    public function testIsLocalUrlParameter(string $base_url, string $url, bool $expected): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getAttribute')
            ->willReturn($base_url);
        $request
            ->method('getQueryParams')
            ->willReturn(['param' => $url]);

        if (!$expected) {
            self::assertSame('default', Validator::queryParams($request)->isLocalUrl()->string('param', 'default'));

            $this->expectException(HttpBadRequestException::class);
        }

        self::assertSame($url, Validator::queryParams($request)->isLocalUrl()->string('param'));
    }

    public function testIsLocalUrlParameterWrongScheme(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request
            ->method('getAttribute')
            ->with('base_url')
            ->willReturn('http://example.local/wt');
        $request
            ->method('getQueryParams')
            ->willReturn(['https' => 'https://example.local/wt/page']);

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isLocalUrl()->string('https');
    }

    public function testIsLocalUrlParameterWrongDomain(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request
            ->method('getAttribute')
            ->with('base_url')
            ->willReturn('http://example.local/wt');
        $request
            ->method('getQueryParams')
            ->willReturn(['invalid' => 'http://example.com/wt/page']);

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isLocalUrl()->string('invalid');
    }

    public function testIsLocalUrlParameterWrongType(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request
            ->method('getQueryParams')
            ->willReturn(['wrongtype' => ['42']]);

        $this->expectException(HttpBadRequestException::class);

        Validator::queryParams($request)->isLocalUrl()->isLocalUrl()->string('wrongtype');
    }
}
