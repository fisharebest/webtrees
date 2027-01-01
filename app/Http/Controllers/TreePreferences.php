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

namespace Fisharebest\Webtrees\Http\Controllers;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\ElementInterface;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Elements\UnknownElement;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function array_unique;
use function e;
use function explode;
use function implode;
use function in_array;
use function preg_replace;
use function redirect;
use function route;
use function trim;

final class TreePreferences
{
    use ViewResponseTrait;

    public function __construct(
        private UserService $user_service,
        private Validate $validate,
    ) {
    }

    /** @return array<string> */
    private function facts(string $record_type): array
    {
        $ignore_facts = ['CHAN', 'CHIL', 'FAMC', 'FAMS', 'HUSB', 'SUBM', 'WIFE', 'NAME', 'SEX'];

        return (new Collection(Registry::elementFactory()->make($record_type)->subtags()))
            ->filter(static fn (string $value, string $key): bool => !in_array($key, $ignore_facts, true))
            ->mapWithKeys(static fn (string $value, string $key): array => [$key => $record_type . ':' . $key])
            ->map(static fn (string $tag): ElementInterface => Registry::elementFactory()->make($tag))
            ->filter(static fn (ElementInterface $element): bool => !$element instanceof UnknownElement)
            ->map(static fn (ElementInterface $element): string => $element->label())
            ->sort(I18N::compare(...))
            ->array();
    }

    public function get(Tree $tree): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $data_folder = Registry::filesystem()->dataName();

        $french_calendar_start    = new Date('22 SEP 1792');
        $french_calendar_end      = new Date('31 DEC 1805');
        $gregorian_calendar_start = new Date('15 OCT 1582');

        $surname_list_styles = [
            /* I18N: Layout option for lists of names */
            'style1' => I18N::translate('list'),
            /* I18N: Layout option for lists of names */
            'style2' => I18N::translate('table'),
            /* I18N: Layout option for lists of names */
            'style3' => I18N::translate('tag cloud'),
        ];

        $formats = [
            /* I18N: https://en.wikipedia.org/wiki/Plain_text */
            ''         => I18N::translate('plain text'),
            /* I18N: https://en.wikipedia.org/wiki/Markdown */
            'markdown' => I18N::translate('markdown'),
        ];

        $privacy_options = [
            AccessLevel::Member->value  => AccessLevel::Member->label(),
            AccessLevel::Manager->value => AccessLevel::Manager->label(),
            AccessLevel::Hidden->value  => AccessLevel::Hidden->label(),
        ];

        // For historical reasons, we have two fields in one
        $calendar_formats = explode('_and_', $tree->getPreference('CALENDAR_FORMAT') . '_and_');

        // Split into separate fields
        $relatives_events = explode(',', $tree->getPreference('SHOW_RELATIVES_EVENTS'));

        $pedigree_individual = Registry::individualFactory()->make($tree->getPreference('PEDIGREE_ROOT_ID'), $tree);

        $members = $this->user_service->all()->filter(static fn (UserInterface $user): bool => Auth::isMember($tree, $user));

        $all_surname_traditions = Registry::surnameTraditionFactory()->list();

        $title = I18N::translate('Preferences') . ' — ' . e($tree->title());

        return $this->viewResponse('admin/trees-preferences', [
            'all_family_facts'         => $this->facts('FAM'),
            'all_individual_facts'     => $this->facts('INDI'),
            'all_surname_traditions'   => $all_surname_traditions,
            'calendar_formats'         => $calendar_formats,
            'data_folder'              => $data_folder,
            'formats'                  => $formats,
            'french_calendar_end'      => $french_calendar_end,
            'french_calendar_start'    => $french_calendar_start,
            'gregorian_calendar_start' => $gregorian_calendar_start,
            'members'                  => $members,
            'pedigree_individual'      => $pedigree_individual,
            'privacy_options'          => $privacy_options,
            'relatives_events'         => $relatives_events,
            'surname_list_styles'      => $surname_list_styles,
            'title'                    => $title,
            'tree'                     => $tree,
        ]);
    }

    /**
     * @param array<mixed> $chart_box_tags
     * @param array<mixed> $fam_facts_quick
     * @param array<mixed> $indi_facts_quick
     * @param array<mixed> $quick_required_facts
     * @param array<mixed> $quick_required_famfacts
     * @param array<mixed> $show_relatives_events
     */
    public function post(
        Tree $tree,
        string $calendar_format_0,
        string $calendar_format_1,
        int|null $contact_user_id,
        bool $expand_notes,
        bool $expand_sources,
        string $format_text,
        string|null $gedcom,
        bool $generate_uids,
        bool $hide_gedcom_errors,
        string|null $media_directory,
        AccessLevel $media_upload,
        string $meta_description,
        string $meta_title,
        bool $no_update_chan,
        Individual|null $pedigree_root_id,
        bool $show_counter,
        bool $show_est_list_dates,
        bool $show_fact_icons,
        AccessLevel $show_gedcom_record,
        bool $show_highlight_images,
        bool $show_last_change,
        AccessLevel $show_media_download,
        AccessLevel $show_no_watermark,
        bool $show_parents_age,
        int $show_pedigree_places,
        int $show_pedigree_places_suffix,
        int $sublist_trigger_i,
        string $surname_list_style,
        string $surname_tradition,
        string $title,
        bool $use_silhouette,
        int|null $webmaster_user_id,
        array $chart_box_tags = [],
        array $fam_facts_quick = [],
        array $indi_facts_quick = [],
        array $quick_required_facts = [],
        array $quick_required_famfacts = [],
        array $show_relatives_events = [],
    ): ResponseInterface {
        $calendars = ['none' => ''] + Registry::calendarDateFactory()->supportedCalendars();
        $this->validate->inArrayKeys($calendar_format_0, $calendars, 'calendar_format_0');
        $this->validate->inArrayKeys($calendar_format_1, $calendars, 'calendar_format_1');
        $this->validate->inArray($format_text, ['', 'markdown'], 'format_text');
        $this->validate->between($media_upload->value, AccessLevel::Hidden->value, AccessLevel::Member->value, 'media_upload');
        $this->validate->between($show_gedcom_record->value, AccessLevel::Hidden->value, AccessLevel::Member->value, 'show_gedcom_record');
        $this->validate->between($show_pedigree_places, 1, 9, 'show_pedigree_places');
        $this->validate->between($show_pedigree_places_suffix, 0, 1, 'show_pedigree_places_suffix');
        $this->validate->between($sublist_trigger_i, 0, 99999, 'sublist_trigger_i');
        $this->validate->inArray($surname_list_style, ['style1', 'style2', 'style3'], 'surname_list_style');
        $this->validate->inArrayKeys($surname_tradition, Registry::surnameTraditionFactory()->list(), 'surname_tradition');
        $this->validate->notEmpty($title, 'title');

        $individual_facts = $this->facts('INDI');
        $family_facts     = $this->facts('FAM');
        $this->validateOptions($chart_box_tags, $individual_facts, 'chart_box_tags');
        $this->validateOptions($indi_facts_quick, $individual_facts, 'indi_facts_quick');
        $this->validateOptions($quick_required_facts, $individual_facts, 'quick_required_facts');
        $this->validateOptions($fam_facts_quick, $family_facts, 'fam_facts_quick');
        $this->validateOptions($quick_required_famfacts, $family_facts, 'quick_required_famfacts');
        $this->validate->stringList($show_relatives_events, 'show_relatives_events');
        foreach ($show_relatives_events as $event) {
            $this->validate->inArray($event, [
                '_BIRT_GCHI', '_BIRT_CHIL', '_BIRT_SIBL',
                '_MARR_GCHI', '_MARR_CHIL', '_MARR_SIBL', '_MARR_PARE',
                '_DEAT_GCHI', '_DEAT_CHIL', '_DEAT_SIBL', '_DEAT_PARE', '_DEAT_SPOU', '_DEAT_GPAR',
            ], 'show_relatives_events');
        }

        foreach ([$contact_user_id, $webmaster_user_id] as $user_id) {
            if ($user_id !== null) {
                $user = $this->user_service->find($user_id);
                if ($user === null || !Auth::isMember($tree, $user)) {
                    throw new HttpBadRequestException('Invalid tree contact.');
                }
            }
        }

        if (Auth::isAdmin()) {
            if ($gedcom === null || $media_directory === null) {
                throw new HttpBadRequestException('Missing tree settings.');
            }
            $this->validate->notEmpty($gedcom, 'gedcom');

            // Only accept valid folders for MEDIA_DIRECTORY
            $media_directory = preg_replace('/[:\/\\\\]+/', '/', $media_directory);
            $media_directory = trim($media_directory, '/') . '/';

            // Tree name needs to be unique
            $duplicate = DB::query()
                ->select('*')
                ->from('gedcom')
                ->whereEqual('gedcom_name', $gedcom)
                ->whereNotEqual('gedcom_id', $tree->id())
                ->exists();

            if ($duplicate) {
                FlashMessages::addMessage(I18N::translate('The family tree “%s” already exists.', e($gedcom)), 'danger');
                $gedcom = $tree->name();
            }
        } else {
            $gedcom          = $tree->name();
            $media_directory = $tree->mediaFolder();
        }

        // Store both calendar formats in one setting for compatibility with webtrees 1.x.
        $calendar_format = implode('_and_', array_unique([$calendar_format_0, $calendar_format_1]));
        $tree->setPreference('CALENDAR_FORMAT', $calendar_format);
        $tree->setPreference('CHART_BOX_TAGS', implode(',', $chart_box_tags));
        $tree->setPreference('EXPAND_NOTES', (string) $expand_notes);
        $tree->setPreference('EXPAND_SOURCES', (string) $expand_sources);
        $tree->setPreference('FAM_FACTS_QUICK', implode(',', $fam_facts_quick));
        $tree->setPreference('FORMAT_TEXT', $format_text);
        $tree->setPreference('GENERATE_UIDS', (string) $generate_uids);
        $tree->setPreference('HIDE_GEDCOM_ERRORS', (string) $hide_gedcom_errors);
        $tree->setPreference('INDI_FACTS_QUICK', implode(',', $indi_facts_quick));
        $tree->setPreference('MEDIA_UPLOAD', (string) $media_upload->value);
        $tree->setPreference('META_DESCRIPTION', $meta_description);
        $tree->setPreference('META_TITLE', $meta_title);
        $tree->setPreference('NO_UPDATE_CHAN', (string) $no_update_chan);
        $tree->setPreference('PEDIGREE_ROOT_ID', $pedigree_root_id?->xref() ?? '');
        $tree->setPreference('QUICK_REQUIRED_FACTS', implode(',', $quick_required_facts));
        $tree->setPreference('QUICK_REQUIRED_FAMFACTS', implode(',', $quick_required_famfacts));
        $tree->setPreference('SHOW_COUNTER', (string) $show_counter);
        $tree->setPreference('SHOW_EST_LIST_DATES', (string) $show_est_list_dates);
        $tree->setPreference('SHOW_FACT_ICONS', (string) $show_fact_icons);
        $tree->setPreference('SHOW_GEDCOM_RECORD', (string) $show_gedcom_record->value);
        $tree->setPreference('SHOW_HIGHLIGHT_IMAGES', (string) $show_highlight_images);
        $tree->setPreference('SHOW_LAST_CHANGE', (string) $show_last_change);
        $tree->setPreference('SHOW_MEDIA_DOWNLOAD', (string) $show_media_download->value);
        $tree->setPreference('SHOW_NO_WATERMARK', (string) $show_no_watermark->value);
        $tree->setPreference('SHOW_PARENTS_AGE', (string) $show_parents_age);
        $tree->setPreference('SHOW_PEDIGREE_PLACES', (string) $show_pedigree_places);
        $tree->setPreference('SHOW_PEDIGREE_PLACES_SUFFIX', (string) $show_pedigree_places_suffix);
        $tree->setPreference('SHOW_RELATIVES_EVENTS', implode(',', $show_relatives_events));
        $tree->setPreference('SUBLIST_TRIGGER_I', (string) $sublist_trigger_i);
        $tree->setPreference('SURNAME_LIST_STYLE', $surname_list_style);
        $tree->setPreference('SURNAME_TRADITION', $surname_tradition);
        $tree->setPreference('USE_SILHOUETTE', (string) $use_silhouette);

        DB::query(table: 'gedcom')
            ->whereEqual('gedcom_id', $tree->id())
            ->update([
                'contact_user_id' => $contact_user_id,
                'media_folder'    => $media_directory,
                'gedcom_name'     => $gedcom,
                'support_user_id' => $webmaster_user_id,
                'title'           => $title,
            ]);

        if ($tree->name() !== $gedcom) {
            DB::query(table: 'site_setting')
                ->whereEqual('setting_name', 'DEFAULT_GEDCOM')
                ->whereEqual('setting_value', $tree->name())
                ->update(['setting_value' => $gedcom]);
        }

        FlashMessages::addMessage(I18N::translate('The preferences for the family tree “%s” have been updated.', e($tree->title())), 'success');

        $url = route(ManageTrees::class, ['tree' => $gedcom]);

        return redirect($url);
    }

    /**
     * @param array<mixed> $values
     * @param array<string> $options
     * @phpstan-assert list<string> $values
     */
    private function validateOptions(array $values, array $options, string $name): void
    {
        $this->validate->stringList($values, $name);
        foreach ($values as $value) {
            $this->validate->inArrayKeys($value, $options, $name);
        }
    }
}
