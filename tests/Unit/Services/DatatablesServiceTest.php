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

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\DatatablesRequest;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Services\DatatablesService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function date;
use function json_decode;

use const JSON_THROW_ON_ERROR;

#[CoversClass(DatatablesService::class)]
#[CoversClass(DatatablesRequest::class)]
class DatatablesServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testHandleQueryFiltersSortsAndPaginates(): void
    {
        foreach (['Jane Smith', 'John Smith', 'John Jones'] as $name) {
            DB::query(table: 'log')->insert([
                'log_time'    => date('Y-m-d H:i:s'),
                'log_type'    => 'edit',
                'log_message' => $name,
                'ip_address'  => '127.0.0.1',
            ]);
        }

        $request = new DatatablesRequest(7, 1, 1, ['value' => 'John'], [['column' => '0', 'dir' => 'desc']]);

        $response = (new DatatablesService())->handleQuery(
            $request,
            DB::query()->select('log_message')->from('log')->whereEqual('log_type', 'edit'),
            ['log_message'],
            [],
            static fn (object $row): array => [$row->log_message],
            [],
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(7, $data['draw']);
        self::assertSame(3, $data['recordsTotal']);
        self::assertSame(2, $data['recordsFiltered']);
        self::assertSame([['John Jones']], $data['data']);
    }

    public function testHandleQuerySortsAscending(): void
    {
        foreach (['Jane Smith', 'John Smith', 'John Jones'] as $name) {
            DB::query(table: 'log')->insert([
                'log_time'    => date('Y-m-d H:i:s'),
                'log_type'    => 'edit',
                'log_message' => $name,
                'ip_address'  => '127.0.0.1',
            ]);
        }

        $request = new DatatablesRequest(order: [['column' => '0', 'dir' => 'asc']]);

        $response = (new DatatablesService())->handleQuery(
            $request,
            DB::query()->select('log_message')->from('log')->whereEqual('log_type', 'edit'),
            ['log_message'],
            ['log_message'],
            static fn (object $row): array => [$row->log_message],
            [],
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([['Jane Smith'], ['John Jones'], ['John Smith']], $data['data']);
    }

    public function testHandleQuerySortsByMultipleColumns(): void
    {
        foreach (
            [
                ['auth', 'First'],
                ['edit', 'Second'],
                ['auth', 'Third'],
                ['edit', 'Fourth'],
            ] as [$type, $message]
        ) {
            DB::query(table: 'log')->insert([
                'log_time'    => date('Y-m-d H:i:s'),
                'log_type'    => $type,
                'log_message' => $message,
                'ip_address'  => '127.0.0.1',
            ]);
        }

        $request = new DatatablesRequest(order: [
            ['column' => '0', 'dir' => 'asc'],
            ['column' => '1', 'dir' => 'desc'],
        ]);

        $response = (new DatatablesService())->handleQuery(
            $request,
            DB::query()->select('log_type', 'log_message')->from('log')->whereIn('log_type', ['auth', 'edit']),
            [],
            ['log_type', 'log_message'],
            static fn (object $row): array => [$row->log_type, $row->log_message],
            [],
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([
            ['auth', 'Third'],
            ['auth', 'First'],
            ['edit', 'Second'],
            ['edit', 'Fourth'],
        ], $data['data']);

        $response = (new DatatablesService())->handleQuery(
            $request,
            DB::query()->select('log_type', 'log_message')->from('log')->whereIn('log_type', ['auth', 'edit']),
            [],
            [],
            static fn (object $row): array => [$row->log_type, $row->log_message],
            [],
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([
            ['auth', 'Third'],
            ['auth', 'First'],
            ['edit', 'Second'],
            ['edit', 'Fourth'],
        ], $data['data']);

        $request = new DatatablesRequest(order: [['column' => '0', 'dir' => 'desc']]);

        $response = (new DatatablesService())->handleQuery(
            $request,
            DB::query()->select('log_type', 'log_message')->from('log')->whereIn('log_type', ['auth', 'edit']),
            [],
            ['log_type'],
            static fn (object $row): array => [$row->log_type, $row->log_message],
            ['log_message'],
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([
            ['edit', 'Fourth'],
            ['edit', 'Second'],
            ['auth', 'First'],
            ['auth', 'Third'],
        ], $data['data']);
    }

    public function testHandleQueryReturnsAllRowsWithoutPageLength(): void
    {
        DB::query(table: 'log')->insert([
            'log_time'    => date('Y-m-d H:i:s'),
            'log_type'    => 'edit',
            'log_message' => 'example',
            'ip_address'  => '127.0.0.1',
        ]);

        $response = (new DatatablesService())->handleQuery(
            new DatatablesRequest(search: ['value' => 'nomatch']),
            DB::query()->select('log_message')->from('log')->whereEqual('log_type', 'edit'),
            [],
            [],
            static fn (object $row): array => [$row->log_message],
            [DB::ordinal(1)],
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(1, $data['recordsTotal']);
        self::assertSame(1, $data['recordsFiltered']);
        self::assertSame([['example']], $data['data']);
    }

    public function testHandleQuerySearchesAcrossColumns(): void
    {
        foreach (
            [
                ['john', 'Jane'],
                ['auth', 'John'],
                ['auth', 'Jane'],
            ] as [$type, $message]
        ) {
            DB::query(table: 'log')->insert([
                'log_time'    => date('Y-m-d H:i:s'),
                'log_type'    => $type,
                'log_message' => $message,
                'ip_address'  => '127.0.0.1',
            ]);
        }

        $request = new DatatablesRequest(search: ['value' => 'John']);

        $response = (new DatatablesService())->handleQuery(
            $request,
            DB::query()->select('log_type', 'log_message')->from('log'),
            ['log_type', 'log_message'],
            [],
            static fn (object $row): array => [$row->log_type, $row->log_message],
            ['log_type', 'log_message'],
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(3, $data['recordsTotal']);
        self::assertSame(2, $data['recordsFiltered']);
        self::assertSame([['auth', 'John'], ['john', 'Jane']], $data['data']);
    }

    public function testHandleCollectionFiltersSortsAndPaginates(): void
    {
        $service = new DatatablesService();

        $collection = new Collection([
            ['name' => 'John Doe'],
            ['name' => 'Jane Doe'],
            ['name' => 'Jane Smith'],
        ]);

        $request = new DatatablesRequest(7, 1, 1, ['value' => 'Jane'], [['column' => '0', 'dir' => 'desc']]);

        $response = $service->handleCollection(
            $request,
            $collection,
            ['name'],
            [0 => 'name'],
            static fn (array $row): array => [$row['name']]
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(7, $data['draw']);
        self::assertSame(2, $data['recordsFiltered']);
        self::assertSame([['Jane Doe']], $data['data']);
    }

    /** @return array<string,array{array<mixed>}> */
    public static function invalidOrders(): array
    {
        return [
            'not a list'      => [[1 => ['column' => '0', 'dir' => 'asc']]],
            'missing column'  => [[['dir' => 'asc']]],
            'missing dir'     => [[['column' => '0']]],
            'invalid dir'     => [[['column' => '0', 'dir' => 'up']]],
            'negative column' => [[['column' => '-1', 'dir' => 'asc']]],
            'invalid integer' => [[['column' => '01', 'dir' => 'asc']]],
            'nested column'   => [[['column' => ['0'], 'dir' => 'asc']]],
        ];
    }

    /** @param array<mixed> $order */
    #[DataProvider('invalidOrders')]
    public function testInvalidOrder(array $order): void
    {
        $this->expectException(HttpBadRequestException::class);

        new DatatablesRequest(order: $order);
    }

    public function testInvalidSearch(): void
    {
        $this->expectException(HttpBadRequestException::class);

        new DatatablesRequest(search: ['value' => ['nested']]);
    }

    public function testNegativeOffset(): void
    {
        $this->expectException(HttpBadRequestException::class);

        new DatatablesRequest(start: -1);
    }

    public function testUnknownCollectionColumn(): void
    {
        $this->expectException(HttpBadRequestException::class);

        (new DatatablesService())->handleCollection(
            new DatatablesRequest(order: [['column' => '1', 'dir' => 'asc']]),
            new Collection(),
            [],
            ['name'],
            static fn (array $row): array => $row,
        );
    }

    public function testUnknownQueryColumn(): void
    {
        $this->expectException(HttpBadRequestException::class);

        (new DatatablesService())->handleQuery(
            new DatatablesRequest(order: [['column' => '1', 'dir' => 'asc']]),
            DB::query()->select('log_message')->from('log'),
            [],
            [],
            static fn (object $row): array => [$row->log_message],
            [],
        );
    }
}
