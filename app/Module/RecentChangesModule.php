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

use Carbon\CarbonImmutable;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Comparators\GedcomRecordComparator;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ServerRequestInterface;
use UnexpectedValueException;

use function extract;
use function view;

use const EXTR_OVERWRITE;

class RecentChangesModule extends AbstractModule implements ModuleBlockInterface
{
    use ModuleBlockTrait;

    // Where do we look for change information
    private const string SOURCE_DATABASE = 'database';
    private const string SOURCE_GEDCOM   = 'gedcom';

    private const string DEFAULT_DAYS      = '7';
    private const string DEFAULT_SHOW_USER = '1';
    private const string DEFAULT_SHOW_DATE  = '1';
    private const string DEFAULT_SORT_STYLE = 'date_desc';
    private const string DEFAULT_INFO_STYLE = 'table';
    private const string DEFAULT_SOURCE = self::SOURCE_DATABASE;
    private const int    MAX_DAYS       = 90;

    // Pagination
    private const int LIMIT_LOW  = 10;
    private const int LIMIT_HIGH = 20;

    private UserService $user_service;

    public function __construct(UserService $user_service)
    {
        $this->user_service = $user_service;
    }

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Recent changes');
    }

    public function description(): string
    {
        /* I18N: Description of the “Recent changes” module */
        return I18N::translate('A list of records that have been updated recently.');
    }

    /**
     * @param array<string,string> $config
     */
    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        $days      = (int) $this->getBlockSetting($block_id, 'days', self::DEFAULT_DAYS);
        $infoStyle = $this->getBlockSetting($block_id, 'infoStyle', self::DEFAULT_INFO_STYLE);
        $sortStyle = $this->getBlockSetting($block_id, 'sortStyle', self::DEFAULT_SORT_STYLE);
        $show_user = (bool) $this->getBlockSetting($block_id, 'show_user', self::DEFAULT_SHOW_USER);
        $show_date = (bool) $this->getBlockSetting($block_id, 'show_date', self::DEFAULT_SHOW_DATE);
        $source    = $this->getBlockSetting($block_id, 'source', self::DEFAULT_SOURCE);

        extract($config, EXTR_OVERWRITE);

        if ($source === self::SOURCE_DATABASE) {
            $rows = $this->getRecentChangesFromDatabase($tree, $days);
        } else {
            $rows = $this->getRecentChangesFromGenealogy($tree, $days);
        }

        switch ($sortStyle) {
            case 'name':
                $rows  = $rows->sort(static fn (object $x, object $y): int => GedcomRecordComparator::byName($x->record, $y->record));
                $order = [[1, 'asc']];
                break;

            case 'date_asc':
                $rows  = $rows->sort(static fn (object $x, object $y): int => $x->time <=> $y->time);
                $order = [[2, 'asc']];
                break;

            default:
            case 'date_desc':
                $rows  = $rows->sort(static fn (object $x, object $y): int => $y->time <=> $x->time);
                $order = [[2, 'desc']];
                break;
        }

        if ($rows->isEmpty()) {
            $content = I18N::plural('There have been no changes within the last %s day.', 'There have been no changes within the last %s days.', $days, I18N::number($days));
        } elseif ($infoStyle === 'list') {
            $content = view('modules/recent-changes/changes-list', [
                'id'         => $block_id,
                'limit_low'  => self::LIMIT_LOW,
                'limit_high' => self::LIMIT_HIGH,
                'rows'       => $rows->values(),
                'show_date'  => $show_date,
                'show_user'  => $show_user,
            ]);
        } else {
            $content = view('modules/recent-changes/changes-table', [
                'limit_low'  => self::LIMIT_LOW,
                'limit_high' => self::LIMIT_HIGH,
                'rows'       => $rows,
                'show_date'  => $show_date,
                'show_user'  => $show_user,
                'order'      => $order,
            ]);
        }

        if ($context !== self::CONTEXT_EMBED) {
            return view('modules/block-template', [
                'block'      => $this->blockCssClass(),
                'id'         => $block_id,
                'config_url' => $this->configUrl($tree, $context, $block_id),
                'title'      => I18N::plural('Changes in the last %s day', 'Changes in the last %s days', $days, I18N::number($days)),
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
        $fields     = new RequestBody($request);
        $validate   = new Validate();
        $days       = $fields->integer('days');
        $info_style = $fields->string('infoStyle');
        $sort_style = $fields->string('sortStyle');
        $show_date  = $fields->boolean('show_date');
        $show_user  = $fields->boolean('show_user');
        $source     = $fields->string('source');

        $validate->between($days, 1, self::MAX_DAYS, 'days');
        $validate->inArrayKeys($info_style, $this->infoStyles(), 'infoStyle');
        $validate->inArrayKeys($sort_style, $this->sortStyles(), 'sortStyle');
        $validate->inArrayKeys($source, $this->sources(), 'source');

        $this->setBlockSetting($block_id, 'days', (string) $days);
        $this->setBlockSetting($block_id, 'infoStyle', $info_style);
        $this->setBlockSetting($block_id, 'sortStyle', $sort_style);
        $this->setBlockSetting($block_id, 'show_date', (string) $show_date);
        $this->setBlockSetting($block_id, 'show_user', (string) $show_user);
        $this->setBlockSetting($block_id, 'source', $source);
    }

    /**
     * An HTML form to edit block settings
     */
    public function editBlockConfiguration(Tree $tree, int $block_id): string
    {
        $days      = (int) $this->getBlockSetting($block_id, 'days', self::DEFAULT_DAYS);
        $infoStyle = $this->getBlockSetting($block_id, 'infoStyle', self::DEFAULT_INFO_STYLE);
        $sortStyle = $this->getBlockSetting($block_id, 'sortStyle', self::DEFAULT_SORT_STYLE);
        $show_date = $this->getBlockSetting($block_id, 'show_date', self::DEFAULT_SHOW_DATE);
        $show_user = $this->getBlockSetting($block_id, 'show_user', self::DEFAULT_SHOW_USER);
        $source    = $this->getBlockSetting($block_id, 'source', self::DEFAULT_SOURCE);

        return view('modules/recent-changes/config', [
            'days'        => $days,
            'infoStyle'   => $infoStyle,
            'info_styles' => $this->infoStyles(),
            'max_days'    => self::MAX_DAYS,
            'sortStyle'   => $sortStyle,
            'sort_styles' => $this->sortStyles(),
            'source'      => $source,
            'sources'     => $this->sources(),
            'show_date'   => $show_date,
            'show_user'   => $show_user,
        ]);
    }

    /**
     * Find records that have changed since a given julian day
     *
     * @param Tree $tree Changes for which tree
     * @param int  $days Number of days
     *
     * @return Collection<object{record:GedcomRecord,time:CarbonImmutable,user:UserInterface}&\stdClass> List of records with changes
     */
    private function getRecentChangesFromDatabase(Tree $tree, int $days): Collection
    {
        $subquery = DB::query()
            ->select(DB::alias(DB::max('change_id'), 'recent_change_id'))
            ->from('change')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('status', ChangeStatus::Accepted->value)
            ->whereNotEqual('new_gedcom', '')
            ->whereGreaterThan('change_time', Registry::timestampFactory()->now()->subDays($days)->toDateTimeString())
            ->groupBy('xref');

        $query = DB::query()
            ->withCte('recent', $subquery)
            ->select('change.*')
            ->from('change')
            ->join('recent', ['recent.recent_change_id' => 'change.change_id']);

        return $query
            ->get(in: Collection::class)
            ->map(fn (object $row): object => (object) [
                'record' => Registry::gedcomRecordFactory()->make($row->xref, $tree, $row->new_gedcom),
                'time'   => Registry::timestampFactory()->fromString($row->change_time),
                'user'   => $this->user_service->find((int) $row->user_id),
            ])
            ->filter(static fn (object $row): bool => $row->record instanceof GedcomRecord && $row->record->canShow())
            ->map(static function (object $row): object {
                if (!$row->record instanceof GedcomRecord || !$row->user instanceof UserInterface) {
                    throw new UnexpectedValueException('Recent change has no accessible record or user.');
                }

                return self::changeRow($row->record, $row->time, $row->user);
            });
    }

    /**
     * Find records that have changed since a given julian day
     *
     * @param Tree $tree Changes for which tree
     * @param int  $days Number of days
     *
     * @return Collection<object{record:GedcomRecord,time:CarbonImmutable,user:UserInterface}&\stdClass> List of records with changes
     */
    private function getRecentChangesFromGenealogy(Tree $tree, int $days): Collection
    {
        $julian_day = Registry::timestampFactory()->todayJulianDay() - $days;

        $individuals = DB::query()
            ->select('individuals.*')
            ->from('dates')
            ->join('individuals', ['d_file' => 'i_file', 'd_gid' => 'i_id'])
            ->whereEqual('d_file', $tree->id())
            ->whereGreaterThanOrEqual('d_julianday1', $julian_day)
            ->whereEqual('d_fact', 'CHAN')
            ->get(in: Collection::class)
            ->map(Registry::individualFactory()->mapper($tree))
            ->filter(Individual::accessFilter());

        $families = DB::query()
            ->select('families.*')
            ->from('dates')
            ->join('families', ['d_file' => 'f_file', 'd_gid' => 'f_id'])
            ->whereEqual('d_file', $tree->id())
            ->whereGreaterThanOrEqual('d_julianday1', $julian_day)
            ->whereEqual('d_fact', 'CHAN')
            ->get(in: Collection::class)
            ->map(Registry::familyFactory()->mapper($tree))
            ->filter(Family::accessFilter());

        return (new Collection([...$individuals, ...$families]))
            ->map(function (GedcomRecord $record): object {
                $user = $this->user_service->findByUserName($record->lastChangeUser());

                return self::changeRow($record, $record->lastChangeTimestamp(), $user ?? new User(0, '…', '…', ''));
            });
    }

    /**
     * @return object{record:GedcomRecord,time:CarbonImmutable,user:UserInterface}&\stdClass
     */
    private static function changeRow(GedcomRecord $record, CarbonImmutable $time, UserInterface $user): object
    {
        return (object) ['record' => $record, 'time' => $time, 'user' => $user];
    }

    /** @return array<string,string> */
    private function infoStyles(): array
    {
        return [
            /* I18N: An option in a list-box */
            'list'  => I18N::translate('list'),
            /* I18N: An option in a list-box */
            'table' => I18N::translate('table'),
        ];
    }

    /** @return array<string,string> */
    private function sortStyles(): array
    {
        return [
            /* I18N: An option in a list-box */
            'name'      => I18N::translate('sort by name'),
            /* I18N: An option in a list-box */
            'date_asc'  => I18N::translate('sort by date, oldest first'),
            /* I18N: An option in a list-box */
            'date_desc' => I18N::translate('sort by date, newest first'),
        ];
    }

    /** @return array<string,string> */
    private function sources(): array
    {
        return [
            /* I18N: An option in a list-box */
            self::SOURCE_DATABASE => I18N::translate('show changes made in webtrees'),
            /* I18N: An option in a list-box */
            self::SOURCE_GEDCOM   => I18N::translate('show changes recorded in the genealogy data'),
        ];
    }
}
