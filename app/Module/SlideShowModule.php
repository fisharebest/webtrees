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

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Elements\SourceMediaType;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ServerRequestInterface;

use function array_filter;
use function array_keys;
use function in_array;
use function str_contains;
use function strtolower;
use function view;

class SlideShowModule extends AbstractModule implements ModuleBlockInterface
{
    use ModuleBlockTrait;

    // Show media linked to events or individuals.
    private const string LINK_ALL        = 'all';
    private const string LINK_EVENT      = 'event';
    private const string LINK_INDIVIDUAL = 'indi';

    // How long to show each slide (seconds)
    private const string DEFAULT_DELAY = '6';

    private const array FILTER_DEFAULTS = [
        SourceMediaType::VALUE_AUDIO       => '0',
        SourceMediaType::VALUE_BOOK        => '1',
        SourceMediaType::VALUE_CARD        => '1',
        SourceMediaType::VALUE_CERTIFICATE => '1',
        SourceMediaType::VALUE_COAT        => '1',
        SourceMediaType::VALUE_DOCUMENT    => '1',
        SourceMediaType::VALUE_ELECTRONIC  => '1',
        SourceMediaType::VALUE_FICHE       => '1',
        SourceMediaType::VALUE_FILM        => '1',
        SourceMediaType::VALUE_MAGAZINE    => '1',
        SourceMediaType::VALUE_MANUSCRIPT  => '1',
        SourceMediaType::VALUE_MAP         => '1',
        SourceMediaType::VALUE_NEWSPAPER   => '1',
        SourceMediaType::VALUE_OTHER       => '1',
        SourceMediaType::VALUE_PAINTING    => '1',
        SourceMediaType::VALUE_PHOTO       => '1',
        SourceMediaType::VALUE_TOMBSTONE   => '1',
        SourceMediaType::VALUE_VIDEO       => '0',
    ];

    // New data is normalized.  Old data may contain jpg/jpeg, tif/tiff.
    private const array SUPPORTED_FORMATS = ['BMP', 'GIF', 'JPEG', 'JPG', 'PNG', 'TIF', 'TIFF', 'WEBP'];

    private LinkedRecordService $linked_record_service;

    public function __construct(LinkedRecordService $linked_record_service)
    {
        $this->linked_record_service = $linked_record_service;
    }

    public function description(): string
    {
        /* I18N: Description of the “Slide show” module */
        return I18N::translate('Random images from the current family tree.');
    }

    /**
     * Generate the HTML content of this block.
     *
     * @param array<string,string> $config
     */
    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        $request       = Registry::container()->get(ServerRequestInterface::class);
        $default_start = (bool) $this->getBlockSetting($block_id, 'start');
        $default_delay = (int) $this->getBlockSetting($block_id, 'delay', self::DEFAULT_DELAY);
        $filter_links  = $this->getBlockSetting($block_id, 'filter', self::LINK_ALL);
        $controls      = (bool) $this->getBlockSetting($block_id, 'controls', '1');
        $query         = new RequestQuery($request);

        // Other blocks on the same page may use these query parameters.
        try {
            $start = $query->boolean('start', $default_start);
        } catch (HttpBadRequestException) {
            $start = $default_start;
        }

        try {
            $delay = $query->integer('delay', $default_delay);
            (new Validate())->between($delay, 1, 999, 'delay');
        } catch (HttpBadRequestException) {
            $delay = $default_delay;
        }

        $filter_types = array_keys(array_filter($this->filters($block_id), static fn (string $enabled): bool => $enabled === '1'));

        // The type "other" includes media without a type.
        if (in_array(SourceMediaType::VALUE_OTHER, $filter_types, true)) {
            $filter_types[] = '';
        }

        // We can apply the filters using SQL, but it is more efficient to shuffle in PHP.
        $random_row = DB::query()
            ->select('media.*')
            ->from('media')
            ->join('media_file', ['media_file.m_file' => 'media.m_file', 'media_file.m_id' => 'media.m_id'])
            ->whereEqual('media.m_file', $tree->id())
            ->whereIn('media_file.multimedia_format', [...self::SUPPORTED_FORMATS, ''])
            ->whereIn('media_file.source_media_type', $filter_types)
            ->get(in: Collection::class)
            ->shuffle()
            ->first(function (object $row) use ($filter_links, $tree): bool {
                $media = Registry::mediaFactory()->make($row->m_id, $tree, $row->m_gedcom);

                if ($media === null || !$media->canShow() || $media->firstImageFile() === null) {
                    return false;
                }

                foreach ($this->linked_record_service->linkedIndividuals($media) as $individual) {
                    switch ($filter_links) {
                        case self::LINK_ALL:
                            return true;

                        case self::LINK_INDIVIDUAL:
                            return str_contains($individual->gedcom(), "\n1 OBJE @" . $media->xref() . '@');

                        case self::LINK_EVENT:
                            return str_contains($individual->gedcom(), "\n2 OBJE @" . $media->xref() . '@');
                    }
                }

                return false;
            });

        $random_media = null;

        if ($random_row !== null) {
            $random_media = Registry::mediaFactory()->make($random_row->m_id, $tree, $random_row->m_gedcom);
        }

        if ($random_media instanceof Media) {
            $content = view('modules/random-media/slide-show', [
                'block_id'            => $block_id,
                'delay'               => $delay,
                'linked_families'     => $this->linked_record_service->linkedFamilies($random_media),
                'linked_individuals'  => $this->linked_record_service->linkedIndividuals($random_media),
                'linked_sources'      => $this->linked_record_service->linkedSources($random_media),
                'media'               => $random_media,
                'media_file'          => $random_media->firstImageFile(),
                'show_controls'       => $controls,
                'start_automatically' => $start,
                'tree'                => $tree,
            ]);
        } else {
            $content = I18N::translate('This family tree has no images to display.');
        }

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

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Slide show');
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
        $validate = new Validate();
        $filter   = $fields->string('filter');
        $delay    = $fields->integer('delay');
        $validate->inArray($filter, [self::LINK_ALL, self::LINK_EVENT, self::LINK_INDIVIDUAL], 'filter');
        $validate->between($delay, 1, 999, 'delay');

        $settings = [
            'filter'   => $filter,
            'controls' => (string) (int) $fields->boolean('controls'),
            'start'    => (string) (int) $fields->boolean('start'),
            'delay'    => (string) $delay,
        ];
        foreach (array_keys(self::FILTER_DEFAULTS) as $type) {
            $settings['filter_' . strtolower($type)] = (string) $fields->boolean($type, false);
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
        $filter   = $this->getBlockSetting($block_id, 'filter', self::LINK_ALL);
        $controls = $this->getBlockSetting($block_id, 'controls', '1');
        $start    = $this->getBlockSetting($block_id, 'start', '0');
        $delay    = (int) $this->getBlockSetting($block_id, 'delay', self::DEFAULT_DELAY);

        $formats = array_filter(Registry::elementFactory()->make('OBJE:FILE:FORM:TYPE')->values(), static fn (string $value): bool => $value !== '');

        return view('modules/random-media/config', [
            'controls' => $controls,
            'filter'   => $filter,
            'filters'  => $this->filters($block_id),
            'formats'  => $formats,
            'start'    => $start,
            'delay'    => $delay,
        ]);
    }

    /** @return array<string,string> */
    private function filters(int $block_id): array
    {
        $filters = [];
        foreach (self::FILTER_DEFAULTS as $type => $default) {
            $filters[$type] = $this->getBlockSetting($block_id, 'filter_' . strtolower($type), $default);
        }

        return $filters;
    }
}
