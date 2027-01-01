<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2027 webtrees development team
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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Parameters;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\AbstractRequestParameters;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(AbstractRequestParameters::class)]
#[CoversClass(RequestAttributes::class)]
#[CoversClass(RequestBody::class)]
#[CoversClass(RequestQuery::class)]
class RequestParametersTest extends TestCase
{
    #[TestWith(["\xFF", 'value'])]
    #[TestWith(["\xFF", ['nested' => 'value']])]
    #[TestWith(['key', "\xFF"])]
    public function testAttributeEncodingIsCheckedOnRead(string $key, mixed $value): void
    {
        $request    = self::createRequest(attributes: ['valid' => 'ok'])->withAttribute('nested', [$key => $value]);
        $attributes = new RequestAttributes($request);

        self::assertSame('ok', $attributes->string('valid'));

        $this->expectException(HttpBadRequestException::class);
        $attributes->array('nested');
    }

    public function testCompleteInputsPreserveNestedFieldsWithoutMergingSources(): void
    {
        $query   = ['type' => 'INDI'];
        $body    = ['type' => 'FAM', 'order' => [['column' => '0', 'dir' => 'asc']]];
        $request = self::createRequest('POST', $query)->withParsedBody($body);

        self::assertSame($query, (new RequestQuery($request))->all());
        self::assertSame($body, (new RequestBody($request))->all());
    }

    /** @param class-string<RequestBody|RequestQuery> $source */
    #[TestWith([RequestBody::class])]
    #[TestWith([RequestQuery::class])]
    public function testCompleteInputsRejectInvalidNestedValues(string $source): void
    {
        $fields  = ['order' => [['column' => "\xFF"]]];
        $request = self::createRequest('POST')->withParsedBody($fields)->withQueryParams($fields);

        $this->expectException(HttpBadRequestException::class);
        (new $source($request))->all();
    }

    public function testInvalidAttributeDoesNotUseBooleanDefault(): void
    {
        $request = self::createRequest(attributes: ['debug' => 'invalid']);

        $this->expectException(HttpBadRequestException::class);
        (new RequestAttributes($request))->boolean('debug', false);
    }

    #[TestWith([null])]
    #[TestWith(['01'])]
    #[TestWith([['1']])]
    public function testInvalidValuesDoNotUseDefaults(mixed $value): void
    {
        $request = self::createRequest('POST')->withParsedBody(['days' => $value]);

        $this->expectException(HttpBadRequestException::class);
        (new RequestBody($request))->integer('days', 7);
    }

    public function testSourcesAreIndependent(): void
    {
        $request = self::createRequest('POST', ['id' => '1', 'title' => 'old'], ['id' => '2'], attributes: ['id' => '3']);
        $query   = new RequestQuery($request);
        $fields  = new RequestBody($request);

        self::assertSame(1, $query->integer('id'));
        self::assertSame(2, $fields->integer('id'));
        self::assertSame(3, (new RequestAttributes($request))->integer('id'));
        self::assertSame('', $fields->string('title', ''));

        $this->expectException(HttpBadRequestException::class);
        $fields->string('title');
    }

    public function testSubmittedEmptyValuesOverrideDefaults(): void
    {
        $request = self::createRequest('POST')->withParsedBody(['filter' => '', 'events' => [], 'title' => '']);
        $fields  = new RequestBody($request);

        self::assertFalse($fields->boolean('filter', true));
        self::assertSame([], $fields->array('events', ['BIRT']));
        self::assertSame('', $fields->string('title', 'default'));
    }
}
