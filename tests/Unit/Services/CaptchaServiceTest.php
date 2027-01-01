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

use DateTimeImmutable;
use Fisharebest\Webtrees\Clock\FrozenClock;
use Fisharebest\Webtrees\Services\CaptchaService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(CaptchaService::class)]
class CaptchaServiceTest extends TestCase
{
    /** @param array<string,mixed> $fields */
    #[TestWith([['first' => 'answer', 'second' => 'answer'], false])]
    #[TestWith([['first' => 'answer'], true])]
    #[TestWith([['first' => ['answer'], 'second' => 'answer'], true])]
    public function testRequiresBothPostedValuesAndConsumesChallenge(array $fields, bool $is_robot): void
    {
        $service = new CaptchaService(new FrozenClock(new DateTimeImmutable('@104')));
        $request = self::createRequest('POST', query: ['second' => 'answer'])->withParsedBody($fields);
        Session::put('captcha-t', 100.0);
        Session::put('captcha-x', 'first');
        Session::put('captcha-y', 'second');
        Session::put('captcha-z', 'answer');

        self::assertSame($is_robot, $service->isRobot($request));
        self::assertTrue($service->isRobot($request));
    }
}
