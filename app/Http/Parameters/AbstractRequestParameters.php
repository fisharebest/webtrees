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

namespace Fisharebest\Webtrees\Http\Parameters;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ScalarConverter;

use function array_key_exists;
use function sprintf;

/**
 * Read one input source. Defaults apply only to absent parameters.
 */
abstract readonly class AbstractRequestParameters
{
    /** @param array<mixed> $parameters */
    protected function __construct(
        protected array $parameters,
        protected ScalarConverter $converter = new ScalarConverter(),
    ) {
    }

    /**
     * @param array<mixed>|null $default
     *
     * @return array<mixed>
     */
    public function array(string $name, array|null $default = null): array
    {
        return $this->converter->castToArray($this->value($name, $default));
    }

    public function boolean(string $name, bool|null $default = null): bool
    {
        return $this->converter->castToBool($this->value($name, $default));
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->parameters);
    }

    public function integer(string $name, int|null $default = null): int
    {
        return $this->converter->castToInt($this->value($name, $default));
    }

    public function string(string $name, string|null $default = null): string
    {
        return $this->converter->castToString($this->value($name, $default));
    }

    private function value(string $name, mixed $default): mixed
    {
        if ($this->has($name)) {
            return $this->parameters[$name];
        }

        return $default ?? throw new HttpBadRequestException(sprintf('The parameter "%s" is missing.', $name));
    }
}
