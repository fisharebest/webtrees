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

namespace Fisharebest\Webtrees\Http\Routing;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\LocalUrl;
use Psr\Http\Message\UriInterface;

final class LocalUrlParameterResolver implements ParameterResolverInterface
{
    public function deserialize(string $value, string $type_name, array $context = []): LocalUrl
    {
        $base_url = $context['base_url'] ?? null;
        if (!$base_url instanceof UriInterface) {
            throw new HttpBadRequestException('Missing or invalid base_url attribute.');
        }

        return LocalUrl::tryFrom($value, $base_url) ?? throw new HttpBadRequestException('Invalid local URL.');
    }

    public function serialize(mixed $value): string|null
    {
        return $value instanceof LocalUrl ? $value->value : null;
    }

    public function supports(string $type_name): bool
    {
        return $type_name === LocalUrl::class;
    }
}
