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

namespace Fisharebest\Webtrees\Http;

use Psr\Http\Message\UriInterface;
use Uri\WhatWg\InvalidUrlException;
use Uri\WhatWg\Url;

use function str_starts_with;

final readonly class LocalUrl
{
    private function __construct(public string $value)
    {
    }

    public static function tryFrom(string $value, UriInterface $base_url): self|null
    {
        try {
            // Compare URLs as a browser would. The slash keeps /application outside /app.
            $base = new Url($base_url . '/');
            $url  = new Url($value);
        } catch (InvalidUrlException) {
            return null;
        }

        if (
            $url->getScheme() !== $base->getScheme() ||
            $url->getAsciiHost() !== $base->getAsciiHost() ||
            $url->getPort() !== $base->getPort() ||
            !str_starts_with($url->getPath(), $base->getPath())
        ) {
            return null;
        }

        return new self($value);
    }
}
