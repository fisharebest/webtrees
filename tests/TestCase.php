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

namespace Fisharebest\Webtrees\Tests;

use Fisharebest\Database\Driver;
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Factories\CacheFactory;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Routes\WebRoutes;
use Fisharebest\Webtrees\Http\Routing\GedcomRecordParameterResolver;
use Fisharebest\Webtrees\Http\Routing\ParameterResolverInterface;
use Fisharebest\Webtrees\Http\Routing\ParameterResolver;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Http\Routing\RouteCollection;
use Fisharebest\Webtrees\Http\Routing\ScalarParameterResolver;
use Fisharebest\Webtrees\Http\Routing\TreeParameterResolver;
use Fisharebest\Webtrees\Http\Routing\UrlGenerator;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Schema\WebtreesSchema;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Webtrees;
use PHPUnit\Framework\Constraint\Callback;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UploadedFileInterface;

use function array_shift;
use function basename;
use function filesize;
use function http_build_query;
use function implode;
use function preg_match;
use function preg_split;
use function str_starts_with;
use function strcspn;
use function strlen;
use function strpos;
use function substr;

use const UPLOAD_ERR_OK;

class TestCase extends \PHPUnit\Framework\TestCase
{
    protected static function createDatabase(): void
    {
        DB::connect(
            driver: Driver::SQLite->value,
            host: '',
            port: '',
            database: ':memory:',
            username: '',
            password: '',
            prefix: 'wt_',
            key: '',
            certificate: '',
            ca: '',
            verify_certificate: false,
        );

        // Create tables
        $webtrees_schema = new WebtreesSchema();
        $webtrees_schema->updateSchema();

        // Create config data
        $webtrees_schema->seedDatabase();

        Registry::cache(new CacheFactory());
    }

    /**
     * Create a request and bind it into the container.
     *
     * @param array<string|array<string>>  $query
     * @param array<string|array<string>>  $params
     * @param array<UploadedFileInterface> $files
     * @param array<string|Tree>           $attributes
     */
    protected static function createRequest(
        string $method = HttpRequestMethod::GET->value,
        array $query = [],
        array $params = [],
        array $files = [],
        array $attributes = []
    ): ServerRequestInterface {
        $server_request_factory = Registry::container()->get(ServerRequestFactoryInterface::class);
        self::assertInstanceOf(ServerRequestFactoryInterface::class, $server_request_factory);

        $uri = 'https://webtrees.test/index.php?' . http_build_query($query);

        $route = new Route(url: '/', controller: static::class, middleware: []);

        $request = $server_request_factory
            ->createServerRequest($method, $uri)
            ->withQueryParams($query)
            ->withParsedBody($params)
            ->withUploadedFiles($files)
            ->withAttribute('base_url', 'https://webtrees.test')
            ->withAttribute('client-ip', '127.0.0.1')
            ->withAttribute('user', new GuestUser())
            ->withAttribute('route', $route);

        foreach ($attributes as $key => $value) {
            $request = $request->withAttribute($key, $value);

            if ($key === 'tree' && $value instanceof Tree) {
                Registry::container()->set(Tree::class, $value);
            }
        }

        Registry::container()->set(ServerRequestInterface::class, $request);

        return $request;
    }

    protected static function createUnrestrictedTreeStub(): Tree
    {
        $tree = self::createStub(Tree::class);
        $tree->method('canShowTag')->willReturn(true);

        return $tree;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $webtrees = new Webtrees();
        $webtrees->bootstrap();

        // This is normally set in middleware.
        Registry::container()->set(ModuleThemeInterface::class, new WebtreesTheme());

        // Need the routing table to generate URLs.
        $routes = new RouteCollection();
        (new WebRoutes())->load($routes);
        $tree_service = new TreeService(new GedcomImportService());
        $parameter_resolver = new ParameterResolver([
            new TreeParameterResolver($tree_service),
            new GedcomRecordParameterResolver(),
            new ScalarParameterResolver(),
        ]);
        Registry::container()->set(RouteCollection::class, $routes);
        Registry::container()->set(ParameterResolverInterface::class, $parameter_resolver);
        Registry::container()->set(UrlGenerator::class, new UrlGenerator($routes, '/', $parameter_resolver));

        I18N::init('en-US');

        (new Gedcom())->registerTags(Registry::elementFactory(), false);

        self::createRequest();
    }

    protected function tearDown(): void
    {
        Session::clear(); // Session data is stored in the super-global
        Site::$preferences = []; // These are cached from the database
    }

    protected function importTree(string $gedcom_file): Tree
    {
        $gedcom_import_service = new GedcomImportService();
        $tree_service          = new TreeService($gedcom_import_service);
        $tree                  = $tree_service->create(basename($gedcom_file), basename($gedcom_file));

        // Creating a new tree will create a header and one individual
        DB::query(table: 'individuals')->whereEqual('i_file', $tree->id())->delete();
        DB::query(table: 'families')->whereEqual('f_file', $tree->id())->delete();
        DB::query(table: 'sources')->whereEqual('s_file', $tree->id())->delete();
        DB::query(table: 'other')->whereEqual('o_file', $tree->id())->delete();
        DB::query(table: 'places')->whereEqual('p_file', $tree->id())->delete();
        DB::query(table: 'placelinks')->whereEqual('pl_file', $tree->id())->delete();
        DB::query(table: 'name')->whereEqual('n_file', $tree->id())->delete();
        DB::query(table: 'dates')->whereEqual('d_file', $tree->id())->delete();
        DB::query(table: 'change')->whereEqual('gedcom_id', $tree->id())->delete();
        DB::query(table: 'link')->whereEqual('l_file', $tree->id())->delete();
        DB::query(table: 'media_file')->whereEqual('m_file', $tree->id())->delete();
        DB::query(table: 'media')->whereEqual('m_file', $tree->id())->delete();

        $records = preg_split('/\n(?=0)/', file_get_contents(__DIR__ . '/data/' . $gedcom_file));

        foreach ($records as $record) {
            $gedcom_import_service->importRecord($record, $tree, false);
        }

        // Import can create cache entries, which can break tests.
        Registry::cache(new CacheFactory());

        return $tree;
    }

    protected function createUploadedFile(string $filename, string $mime_type): UploadedFileInterface
    {
        $stream_factory        = Registry::container()->get(StreamFactoryInterface::class);
        $uploaded_file_factory = Registry::container()->get(UploadedFileFactoryInterface::class);

        self::assertInstanceOf(StreamFactoryInterface::class, $stream_factory);
        self::assertInstanceOf(UploadedFileFactoryInterface::class, $uploaded_file_factory);

        $stream      = $stream_factory->createStreamFromFile($filename);
        $size        = filesize($filename);
        $status      = UPLOAD_ERR_OK;
        $client_name = basename($filename);

        self::assertIsInt($size);

        return $uploaded_file_factory->createUploadedFile($stream, $size, $status, $client_name, $mime_type);
    }

    protected function validateHtmlResponse(ResponseInterface $response): void
    {
        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('content-type'));

        $html = $response->getBody()->getContents();

        self::assertStringStartsWith('<DOCTYPE html>', $html);

        $this->validateHtml(substr($html, strlen('<DOCTYPE html>')));
    }

    protected function validateHtml(string $html): void
    {
        $stack = [];

        do {
            $html = substr($html, strcspn($html, '<>'));

            if (str_starts_with($html, '>')) {
                static::fail('Unescaped > found in HTML');
            }

            if (str_starts_with($html, '<')) {
                if (preg_match('~^</([a-z]+)>~', $html, $match) === 1) {
                    if ($match[1] !== array_pop($stack)) {
                        static::fail('Closing tag matches nothing: ' . $match[0] . ' at ' . implode(':', $stack));
                    }
                    $html = substr($html, strlen($match[0]));
                } elseif (preg_match('~^<([a-z]+)(?:\s+[^\s"\'=<>\/]+(?:=(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>\/]+))?)*\s*(/?)>~', $html, $match) === 1) {
                    $tag = $match[1];
                    $self_closing = $match[2] === '/';

                    $message = 'Tag ' . $tag . ' is not allowed at ' . implode(':', $stack) . '.';

                    switch ($tag) {
                        case 'html':
                            self::assertSame([], $stack);
                            break;
                        case 'head':
                        case 'body':
                            self::assertSame(['head'], $stack);
                            break;
                        case 'div':
                            self::assertNotContains('span', $stack, $message);
                            break;
                    }

                    if (!$self_closing) {
                        $stack[] = $tag;
                    }

                    if ($tag === 'script' && !$self_closing) {
                        $offset = strpos($html, '</script>');
                        self::assertIsInt($offset);
                        $html = substr($html, $offset);
                    } else {
                        $html = substr($html, strlen($match[0]));
                    }
                } else {
                    static::fail('Unrecognised tag: ' . substr($html, 0, 40));
                }
            }
        } while ($html !== '');

        self::assertSame([], $stack);
    }

    /**
     * Workaround for removal of withConsecutive in phpunit 10.
     *
     * @param array<int,mixed> $parameters

     * @return Callback<mixed>
     */
    protected static function withConsecutive(array $parameters): Callback
    {
        return self::callback(static function (mixed $parameter) use ($parameters): bool {
            static $array = null;

            $array ??= $parameters;

            return $parameter === array_shift($array);
        });
    }
}
