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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\SurnameService;
use Fisharebest\Webtrees\Statistics;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ServerRequestInterface;

use function view;

use const PHP_INT_MAX;

class FamilyTreeStatisticsModule extends AbstractModule implements ModuleBlockInterface
{
    use ModuleBlockTrait;

    /** Show this number of surnames by default */
    private const string DEFAULT_NUMBER_OF_SURNAMES = '10';

    private const array CHECKBOXES = [
        'show_last_update',
        'show_common_surnames',
        'stat_indi',
        'stat_fam',
        'stat_sour',
        'stat_media',
        'stat_repo',
        'stat_surname',
        'stat_events',
        'stat_users',
        'stat_first_birth',
        'stat_last_birth',
        'stat_first_death',
        'stat_last_death',
        'stat_long_life',
        'stat_avg_life',
        'stat_most_chil',
        'stat_avg_chil',
    ];

    public function __construct(
        private ModuleService $module_service,
        private SurnameService $surname_service = new SurnameService(),
    ) {
    }

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Statistics');
    }

    public function description(): string
    {
        /* I18N: Description of “Statistics” module */
        return I18N::translate('The size of the family tree, earliest and latest events, common names, etc.');
    }

    /**
     * Generate the HTML content of this block.
     *
     * @param array<string,string> $config
     */
    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        $statistics = Registry::container()->get(Statistics::class);
        $settings   = $this->settings($block_id, $config);

        if ($settings['show_common_surnames'] === '1') {
            $top_surnames = $this->surname_service->topSurnames($tree, (int) $settings['number_of_surnames']);

            // Find a module providing individual lists
            $module = $this->module_service
                ->findByComponent(ModuleListInterface::class, $tree, Auth::user())
                ->first(static fn (ModuleInterface $module): bool => $module instanceof IndividualListModule);

            $surnames = view('lists/surnames-compact-list', [
                'module'   => $module,
                'totals'   => false,
                'surnames' => $top_surnames,
                'tree'     => $tree,
            ]);
        } else {
            $surnames = '';
        }

        $content = view('modules/gedcom-stats/statistics', $settings + ['surnames' => $surnames]);

        $content = $statistics->embedTags($content);

        if ($context !== self::CONTEXT_EMBED) {
            return view('modules/block-template', [
                'block'      => $this->blockCssClass(),
                'id'         => $block_id,
                'config_url' => $this->configUrl($tree, $context, $block_id),
                'title'      => $this->title(),
                'content'    => $content,
            ]);
        }

        return $content;
    }

    /**
     * Should this block load asynchronously using AJAX?
     *
     * Simple blocks are faster in-line, more complex ones can be loaded later.
     */
    public function loadAjax(): bool
    {
        return true;
    }

    /**
     * Can this block be shown on the user’s home page?
     */
    public function isUserBlock(): bool
    {
        return true;
    }

    /**
     * Can this block be shown on the tree’s home page?
     */
    public function isTreeBlock(): bool
    {
        return true;
    }

    /**
     * Update the configuration for a block.
     */
    public function saveBlockConfiguration(ServerRequestInterface $request, int $block_id): void
    {
        $fields   = new RequestBody($request);
        $number   = $fields->integer('number_of_surnames');
        (new Validate())->between($number, 1, PHP_INT_MAX, 'number_of_surnames');

        $settings = ['number_of_surnames' => (string) $number];
        foreach (self::CHECKBOXES as $name) {
            $settings[$name] = (string) $fields->boolean($name, false);
        }

        foreach ($settings as $name => $value) {
            $this->setBlockSetting($block_id, $name, $value);
        }
    }

    /**
     * An HTML form to edit block settings
     */
    public function editBlockConfiguration(Tree $tree, int $block_id): string
    {
        return view('modules/gedcom-stats/config', $this->settings($block_id));
    }

    /**
     * @param array<string,string> $config
     * @return array<string,string>
     */
    private function settings(int $block_id, array $config = []): array
    {
        $settings = [
            'number_of_surnames' => $config['number_of_surnames'] ?? $this->getBlockSetting($block_id, 'number_of_surnames', self::DEFAULT_NUMBER_OF_SURNAMES),
        ];
        foreach (self::CHECKBOXES as $name) {
            $settings[$name] = $config[$name] ?? $this->getBlockSetting($block_id, $name, '1');
        }

        return $settings;
    }
}
