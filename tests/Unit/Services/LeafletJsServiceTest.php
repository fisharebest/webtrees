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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Module\OpenStreetMap;
use Fisharebest\Webtrees\Services\LeafletJsService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function json_encode;

use const JSON_THROW_ON_ERROR;

#[CoversClass(LeafletJsService::class)]
class LeafletJsServiceTest extends TestCase
{
    public function testOpenStreetMapLayersAreIncludedInJson(): void
    {
        $provider = new OpenStreetMap();
        $module_service = self::createStub(ModuleService::class);
        $module_service->method('findByInterface')->willReturn(new Collection([$provider]));

        $config = (new LeafletJsService($module_service))->config();

        self::assertJsonStringEqualsJsonString(
            json_encode([['label' => $provider->title(), 'collapsed' => true, 'children' => $provider->leafletJsTileLayers()]], JSON_THROW_ON_ERROR),
            json_encode($config->mapProviders, JSON_THROW_ON_ERROR),
        );
    }
}
