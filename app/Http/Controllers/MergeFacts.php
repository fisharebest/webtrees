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

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function array_diff_key;
use function array_intersect_key;
use function e;
use function in_array;
use function preg_replace;
use function redirect;
use function route;
use function str_ends_with;
use function str_replace;

final class MergeFacts
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private LinkedRecordService $linked_record_service,
        private Validate $validate,
    ) {
    }

    public function get(Tree $tree, GedcomRecord $xref1, GedcomRecord $xref2): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        if (!$xref1->canMergeWith($xref2)) {
            return redirect(route(MergeRecords::class, [
                'tree'  => $tree,
                'xref1' => $xref1,
                'xref2' => $xref2,
            ]));
        }

        $facts1 = $this->selectableFacts($xref1);
        $facts2 = $this->selectableFacts($xref2);

        return $this->viewResponse('admin/merge-records-step-2', [
            'facts'   => array_intersect_key($facts1, $facts2),
            'facts1'  => array_diff_key($facts1, $facts2),
            'facts2'  => array_diff_key($facts2, $facts1),
            'record1' => $xref1,
            'record2' => $xref2,
            'title'   => I18N::translate('Merge records') . ' — ' . e($tree->title()),
            'tree'    => $tree,
        ]);
    }

    /**
     * @param array<mixed> $keep1
     * @param array<mixed> $keep2
     */
    public function post(
        Tree $tree,
        GedcomRecord $xref1,
        GedcomRecord $xref2,
        array $keep1 = [],
        array $keep2 = [],
    ): ResponseInterface {
        if (!$xref1->canMergeWith($xref2)) {
            return redirect(route(MergeRecords::class, [
                'tree'  => $tree,
                'xref1' => $xref1,
                'xref2' => $xref2,
            ]));
        }

        $this->validate->stringList($keep1, 'keep1');
        $this->validate->stringList($keep2, 'keep2');

        // The form offers shared facts only on the first record.
        $facts1 = $this->selectableFacts($xref1);
        $facts2 = array_diff_key($this->selectableFacts($xref2), $facts1);

        foreach ($keep1 as $id) {
            $this->validate->inArrayKeys($id, $facts1, 'keep1');
        }

        foreach ($keep2 as $id) {
            $this->validate->inArrayKeys($id, $facts2, 'keep2');
        }

        $this->mergeRecords($tree, $xref1, $xref2, $keep1, $keep2);

        return redirect(route(ManageTrees::class, ['tree' => $tree]));
    }

    /**
     * @param list<string> $keep1
     * @param list<string> $keep2
     */
    private function mergeRecords(Tree $tree, GedcomRecord $record1, GedcomRecord $record2, array $keep1, array $keep2): void
    {
        $xref1 = $record1->xref();
        $xref2 = $record2->xref();

        // If we are not auto-accepting, then we can show a link to the pending deletion
        if ($this->user->getPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS) === '1') {
            $record2_name = $record2->fullName();
        } else {
            $record2_name = '<a class="alert-link" href="' . e($record2->url()) . '">' . $record2->fullName() . '</a>';
        }

        // Update records that link to the one we will be removing.
        $linking_records = $this->linked_record_service->allLinkedRecords($record2);

        foreach ($linking_records as $record) {
            if (!$record->isPendingDeletion()) {
                /* I18N: The placeholders are the names of individuals, sources, etc. */
                FlashMessages::addMessage(I18N::translate(
                    'The link from “%1$s” to “%2$s” has been updated.',
                    '<a class="alert-link" href="' . e($record->url()) . '">' . $record->fullName() . '</a>',
                    $record2_name
                ), 'info');
                $gedcom = str_replace('@' . $xref2 . '@', '@' . $xref1 . '@', $record->gedcom());
                $gedcom = preg_replace(
                    '/(\n1.*@.+@.*(?:\n[2-9].*)*)((?:\n1.*(?:\n[2-9].*)*)*\1)/',
                    '$2',
                    $gedcom
                );
                $record->updateRecord($gedcom, true);
            }
        }

        // Update any linked user-accounts
        DB::query(table: 'user_gedcom_setting')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereIn('setting_name', [UserInterface::PREF_TREE_ACCOUNT_XREF, UserInterface::PREF_TREE_DEFAULT_XREF])
            ->whereEqual('setting_value', $xref2)
            ->update(['setting_value' => $xref1]);

        // Merge stories, etc.
        DB::query(table: 'block')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('xref', $xref2)
            ->update(['xref' => $xref1]);

        // Merge hit counters
        $hits = DB::query()
            ->from('hit_counter')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereIn('page_parameter', [$xref1, $xref2])
            ->groupBy('page_name')
            ->pluck(DB::sum('page_count'), 'page_name');

        foreach ($hits as $page_name => $page_count) {
            DB::query(table: 'hit_counter')->insertOrUpdate([
                'gedcom_id'      => $tree->id(),
                'page_name'      => $page_name,
                'page_parameter' => $xref1,
            ], [
                'page_count' => $page_count,
            ]);
        }

        DB::query(table: 'hit_counter')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('page_parameter', $xref2)
            ->delete();

        $gedcom = '0 @' . $record1->xref() . '@ ' . $record1->tag();

        foreach ($record1->facts() as $fact) {
            if (in_array($fact->id(), $keep1, true)) {
                $gedcom .= "\n" . $fact->gedcom();
            }
        }

        foreach ($record2->facts() as $fact) {
            if (in_array($fact->id(), $keep2, true)) {
                $gedcom .= "\n" . $fact->gedcom();
            }
        }

        DB::query(table: 'favorite')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('xref', $xref2)
            ->update(['xref' => $xref1]);

        $record1->updateRecord($gedcom, true);
        $record2->deleteRecord();

        /* I18N: Records are individuals, sources, etc. */
        FlashMessages::addMessage(I18N::translate(
            'The records “%1$s” and “%2$s” have been merged.',
            '<a class="alert-link" href="' . e($record1->url()) . '">' . $record1->fullName() . '</a>',
            $record2_name
        ), 'success');
    }

    /** @return array<string,Fact> */
    private function selectableFacts(GedcomRecord $record): array
    {
        $facts = [];

        foreach ($record->facts() as $fact) {
            if (!$fact->isPendingDeletion() && !str_ends_with($fact->tag(), ':CHAN')) {
                $facts[$fact->id()] = $fact;
            }
        }

        return $facts;
    }
}
