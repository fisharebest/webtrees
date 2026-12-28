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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Module\OpenStreetMap;

use function array_filter;
use function array_map;
use function array_values;
use function str_contains;

#[CoversClass(OpenStreetMap::class)]
class OpenStreetMapTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(OpenStreetMap::class));
    }

    public function testSubdomainsOnlyWhereTheUrlUsesThem(): void
    {
        $module = new OpenStreetMap();

        foreach ($module->leafletJsTileLayers() as $layer) {
            $uses_subdomains = str_contains($layer->url, '{s}');

            self::assertSame($uses_subdomains, isset($layer->subdomains), $layer->label);
        }
    }

    public function testDefaultLayerFollowsTheInterfaceLanguage(): void
    {
        $expected = [
            'de'    => 'OpenStreetMapsDeutsch',
            'fr'    => 'OpenStreetMapsFrench',
            'en-US' => 'OpenStreetMapsMapnik',
        ];

        foreach ($expected as $language => $layer_name) {
            I18N::init($language);

            $layers   = (new OpenStreetMap())->leafletJsTileLayers();
            $defaults = array_filter($layers, static fn (object $layer): bool => $layer->default);
            $names    = array_values(array_map(static fn (object $layer): string => $layer->localName, $defaults));

            self::assertSame([$layer_name], $names, $language);
        }
    }
}
