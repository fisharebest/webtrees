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

namespace Fisharebest\Webtrees\Module;

use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ServerRequestInterface;

use function str_contains;
use function strlen;

use const PHP_INT_MAX;

trait EditNewsTrait
{
    /** @return array{subject:string,body:string,updated:string} */
    private function newsFields(ServerRequestInterface $request): array
    {
        $fields   = new RequestBody($request);
        $subject  = $fields->string('subject');
        $body     = $fields->string('body');
        $updated  = Registry::timestampFactory()->now();

        if (!$fields->boolean('use-current-timestamp', false)) {
            $timestamp = $fields->string('timestamp');
            if (str_contains($timestamp, "\0")) {
                throw new HttpBadRequestException();
            }

            // Browsers omit seconds when they are zero.
            $format  = strlen($timestamp) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';
            $updated = DateTimeImmutable::createFromFormat('!' . $format, $timestamp, $updated->getTimezone());
            if ($updated === false || $updated->format($format) !== $timestamp) {
                throw new HttpBadRequestException();
            }
        }

        return [
            'subject' => $this->html_service->sanitize($subject),
            'body'    => $this->html_service->sanitize($body),
            'updated' => $updated->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ];
    }

    private function newsId(ServerRequestInterface $request, bool $allow_new = false): int
    {
        $default = $allow_new ? 0 : null;
        $news_id = (new RequestQuery($request))->integer('news_id', $default);
        (new Validate())->between($news_id, $allow_new ? 0 : 1, PHP_INT_MAX, 'news_id');

        return $news_id;
    }
}
