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

use InvalidArgumentException;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;

use function mb_check_encoding;
use function str_ends_with;

final readonly class BaseUrlFactory
{
    public function __construct(private UriFactoryInterface $uri_factory)
    {
    }

    public function create(string $base_url): UriInterface
    {
        if (!mb_check_encoding($base_url, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid UTF-8 in base_url.');
        }

        $uri    = $this->uri_factory->createUri($base_url);
        $scheme = $uri->getScheme();

        // Routes and asset paths are appended directly to the installation URL.
        if (
            $scheme !== 'http' && $scheme !== 'https' ||
            $uri->getHost() === '' ||
            $uri->getUserInfo() !== '' ||
            $uri->getQuery() !== '' ||
            $uri->getFragment() !== '' ||
            str_ends_with($uri->getPath(), '/')
        ) {
            throw new InvalidArgumentException('Invalid base_url. Expected an absolute HTTP or HTTPS URL without a trailing slash.');
        }

        return $uri;
    }
}
