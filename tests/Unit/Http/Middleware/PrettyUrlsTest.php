<?php

declare(strict_types=1);

namespace Fisharebest\Webtrees\Tests\Unit\Http\Middleware;

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\PrettyUrls;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(PrettyUrls::class)]
class PrettyUrlsTest extends TestCase
{
    #[TestWith(['https://example.com', '/ping', '/ping'])]
    #[TestWith(['https://example.com', '/index.php?route=%2Fping', '/ping'])]
    #[TestWith(['https://example.com/foo', '/foo/ping', '/foo/ping'])]
    #[TestWith(['https://example.com/foo', '/foo/index.php?route=%2Ffoo%2Fping', '/foo/ping'])]
    public function testRoutePathExcludesInstallationDirectory(string $base_url, string $url, string $public_path): void
    {
        $uri_factory     = Registry::container()->get(UriFactoryInterface::class);
        $uri             = $uri_factory->createUri('https://example.com' . $url);
        $request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        $request         = $request_factory->createServerRequest('GET', $uri)->withAttribute('base_url', $base_url);
        $handler         = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with(
                self::callback(static function (ServerRequestInterface $request) use ($public_path): bool {
                    self::assertSame($public_path, $request->getUri()->getPath());
                    self::assertSame('/ping', $request->getAttribute('route_path'));

                    return true;
                })
            )
            ->willReturn(self::createStub(ResponseInterface::class));

        $middleware = new PrettyUrls();
        $middleware->process($request, $handler);
    }

    public function testRouteParameterIsRedirectedToPrettyUrl(): void
    {
        $uri_factory     = Registry::container()->get(UriFactoryInterface::class);
        $uri             = $uri_factory->createUri('https://example.com/foo/index.php?route=/foo/bar');
        $request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        $request         = $request_factory->createServerRequest('GET', $uri)->withAttribute('rewrite_urls', '1');
        $handler         = self::createStub(RequestHandlerInterface::class);
        $middleware      = new PrettyUrls();
        $response        = $middleware->process($request, $handler);

        self::assertSame(HttpStatusCode::PermanentRedirect->value, $response->getStatusCode());
        self::assertSame('https://example.com/foo/bar', $response->getHeaderLine('Location'));
    }

    public function testRouteParameterShouldBeFirst(): void
    {
        $uri_factory     = Registry::container()->get(UriFactoryInterface::class);
        $uri             = $uri_factory->createUri('https://example.com/foo/index.php?foo=bar&route=/bar/baz');
        $request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        $request         = $request_factory->createServerRequest('GET', $uri);
        $handler         = self::createStub(RequestHandlerInterface::class);
        $middleware      = new PrettyUrls();

        $this->expectException(HttpBadRequestException::class);

        $middleware->process($request, $handler);
    }

    public function testTrailingIndexPhpIsRemoved(): void
    {
        $uri_factory     = Registry::container()->get(UriFactoryInterface::class);
        $uri             = $uri_factory->createUri('https://example.com/foo/index.php');
        $request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        $request         = $request_factory->createServerRequest('GET', $uri)->withAttribute('base_url', 'https://example.com/foo');
        $handler         = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with(
                self::callback(function (
                    ServerRequestInterface $request
                ) {
                    self::assertSame('/foo/', $request->getUri()->getPath());
                    self::assertSame('/', $request->getAttribute('route_path'));

                    return true;
                })
            )
            ->willReturn(self::createStub(ResponseInterface::class));

        $middleware = new PrettyUrls();
        $middleware->process($request, $handler);
    }

    public function testMissingRouteParameterIsPassedThrough(): void
    {
        $uri_factory     = Registry::container()->get(UriFactoryInterface::class);
        $uri             = $uri_factory->createUri('https://example.com/foo');
        $request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        $request         = $request_factory->createServerRequest('GET', $uri)->withAttribute('base_url', 'https://example.com');
        $handler         = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with(
                self::callback(function (
                    ServerRequestInterface $request
                ) {
                    self::assertSame('/foo', $request->getUri()->getPath());

                    return true;
                })
            )
            ->willReturn(self::createStub(ResponseInterface::class));

        $middleware = new PrettyUrls();
        $middleware->process($request, $handler);
    }

    public function testInvalidRouteParameterIsRemoved(): void
    {
        $uri_factory     = Registry::container()->get(UriFactoryInterface::class);
        $uri             = $uri_factory->createUri('https://example.com/foo?route%5B%5D=1&route%5B%5D=2');
        $request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        $request         = $request_factory->createServerRequest('GET', $uri)->withAttribute('base_url', 'https://example.com');
        $handler         = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with(
                self::callback(function (
                    ServerRequestInterface $request
                ) {
                    self::assertSame('https://example.com/foo', $request->getUri()->__toString());

                    return true;
                })
            )
            ->willReturn(self::createStub(ResponseInterface::class));

        $middleware = new PrettyUrls();
        $middleware->process($request, $handler);
    }

    public function testUriUnalteredWhenNoRouteParameter(): void
    {
        $uri_factory     = Registry::container()->get(UriFactoryInterface::class);
        $uri             = $uri_factory->createUri('https://example.com/foo/bar');
        $request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        $request         = $request_factory->createServerRequest('GET', $uri)->withAttribute('base_url', 'https://example.com');
        $handler         = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with(
                self::callback(function (
                    ServerRequestInterface $r
                ) use ($request) {
                    self::assertSame($request->getUri(), $r->getUri());

                    return true;
                })
            )
            ->willReturn(self::createStub(ResponseInterface::class));

        $middleware = new PrettyUrls();
        $middleware->process($request, $handler);
    }
}
