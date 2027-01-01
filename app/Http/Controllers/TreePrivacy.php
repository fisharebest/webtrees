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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Elements\UnknownElement;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use stdClass;

use function array_merge;
use function count;
use function e;
use function in_array;
use function redirect;
use function route;
use function uasort;

final class TreePrivacy
{
    use ViewResponseTrait;

    public function __construct(
        private Validate $validate,
    ) {
    }

    public function get(Tree $tree): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $title = e($tree->name()) . ' — ' . I18N::translate('Privacy');

        return $this->viewResponse('admin/trees-privacy', [
            'all_tags'             => $this->tagsForPrivacy(),
            'privacy_constants'    => Auth::privacyRuleNames(),
            'privacy_restrictions' => $this->privacyRestrictions(tree: $tree),
            'title'                => $title,
            'tree'                 => $tree,
        ]);
    }

    /**
     * @param array<mixed> $delete
     * @param array<mixed> $xref
     * @param array<mixed> $tag_type
     * @param array<mixed> $resn
     */
    public function post(
        Tree $tree,
        int $hide_live_people,
        int|null $keep_alive_years_birth,
        int|null $keep_alive_years_death,
        int $max_alive_age,
        int $require_authentication,
        AccessLevel $show_dead_people,
        AccessLevel $show_living_names,
        int $show_private_relationships,
        bool $include_in_sitemap = false,
        array $delete = [],
        array $resn = [],
        array $tag_type = [],
        array $xref = [],
    ): ResponseInterface {
        $keep_alive_years_birth ??= 0;
        $keep_alive_years_death ??= 0;
        $this->validate->between($hide_live_people, 0, 1, 'hide_live_people');
        $this->validate->between($keep_alive_years_birth, 0, 999, 'keep_alive_years_birth');
        $this->validate->between($keep_alive_years_death, 0, 999, 'keep_alive_years_death');
        $this->validate->between($max_alive_age, 1, 9999, 'max_alive_age');
        $this->validate->between($require_authentication, 0, 1, 'require_authentication');
        $this->validate->between($show_dead_people->value, AccessLevel::Member->value, AccessLevel::Public->value, 'show_dead_people');
        $this->validate->between($show_living_names->value, AccessLevel::Manager->value, AccessLevel::Public->value, 'show_living_names');
        $this->validate->between($show_private_relationships, 0, 1, 'show_private_relationships');
        $this->validate->stringList($delete, 'delete');
        $this->validate->stringList($xref, 'xref');
        $this->validate->stringList($tag_type, 'tag_type');
        $this->validate->stringList($resn, 'resn');

        if (count($xref) !== count($tag_type) || count($xref) !== count($resn)) {
            throw new HttpBadRequestException('Mismatched privacy rules.');
        }

        foreach ($delete as $id) {
            if ((string) (int) $id !== $id || (int) $id < 1) {
                throw new HttpBadRequestException('Invalid privacy rule ID.');
            }
        }

        $tags  = $this->tagsForPrivacy();
        $rules = Auth::privacyRuleNames();
        foreach ($xref as $index => $record) {
            if ($record !== '') {
                $this->validate->xref($record, 'xref');
            }
            $this->validate->inArrayKeys($tag_type[$index], $tags, 'tag_type');
            $this->validate->inArrayKeys($resn[$index], $rules, 'resn');
        }

        $restrictions = DB::query(table: 'default_resn')->whereEqual('gedcom_id', $tree->id());
        $restrictions->whereIn('default_resn_id', $delete)->delete();

        foreach ($xref as $index => $record) {
            $tag = $tag_type[$index];
            if ($record === '' && $tag === '') {
                continue;
            }

            $existing = $record === '' ? $restrictions->whereNull('xref') : $restrictions->whereEqual('xref', $record);
            $existing = $tag === '' ? $existing->whereNull('tag_type') : $existing->whereEqual('tag_type', $tag);
            $existing->delete();

            DB::query(table: 'default_resn')->insert([
                'gedcom_id' => $tree->id(),
                'xref'      => $record === '' ? null : $record,
                'tag_type'  => $tag === '' ? null : $tag,
                'resn'      => $resn[$index],
                'updated'   => DB::now(),
            ]);
        }

        DB::query(table: 'gedcom')
            ->whereEqual('gedcom_id', $tree->id())
            ->update([
                'private' => $require_authentication,
            ]);

        $tree->setPreference('HIDE_LIVE_PEOPLE', (string) $hide_live_people);
        $tree->setPreference('KEEP_ALIVE_YEARS_BIRTH', (string) $keep_alive_years_birth);
        $tree->setPreference('KEEP_ALIVE_YEARS_DEATH', (string) $keep_alive_years_death);
        $tree->setPreference('MAX_ALIVE_AGE', (string) $max_alive_age);
        $tree->setPreference('SHOW_DEAD_PEOPLE', (string) $show_dead_people->value);
        $tree->setPreference('SHOW_LIVING_NAMES', (string) $show_living_names->value);
        $tree->setPreference('SHOW_PRIVATE_RELATIONSHIPS', (string) $show_private_relationships);
        $tree->setPreference('include_in_sitemap', (string) $include_in_sitemap);
        FlashMessages::addMessage(I18N::translate('The preferences for the family tree “%s” have been updated.', e($tree->title())), 'success');

        return redirect(route(ManageTrees::class, ['tree' => $tree]));
    }

    /**
     * The current privacy restrictions for a tree.
     *
     * @return list<object{default_resn_id:int,resn:string,xref:string,record:GedcomRecord|null,label:string}>
     */
    private function privacyRestrictions(Tree $tree): array
    {
        return DB::query()
            ->select('*')
            ->from('default_resn')
            ->whereEqual('gedcom_id', $tree->id())
            ->get(in: Collection::class)
            ->map(static function (stdClass $row) use ($tree): object {
                $record = null;

                if ($row->xref !== null) {
                    $record = Registry::gedcomRecordFactory()->make($row->xref, $tree);
                }

                $label = '';

                if ($row->tag_type) {
                    $label = $row->tag_type;

                    foreach (['', Family::RECORD_TYPE . ':', Individual::RECORD_TYPE . ':'] as $prefix) {
                        $element = Registry::elementFactory()->make($prefix . $row->tag_type);

                        if (!$element instanceof UnknownElement) {
                            $label = $element->label();
                            break;
                        }
                    }
                }

                return (object) [
                    'default_resn_id' => (int) $row->default_resn_id,
                    'resn'            => $row->resn,
                    'record'          => $record,
                    'xref'            => $row->xref,
                    'label'           => $label,
                ];
            })
            ->sort(static fn (object $x, object $y): int => I18N::compare($x->label, $y->label))
            ->array();
    }

    /**
     * Generate a list of tags that can be used in privacy settings.
     *
     * @return array<string>
     */
    private function tagsForPrivacy(): array
    {
        $tags = [];

        $exclude = ['SEX'];

        foreach ([Family::RECORD_TYPE, Individual::RECORD_TYPE] as $record_type) {
            foreach (Registry::elementFactory()->make($record_type)->subtags() as $subtag => $occurrence) {
                if (!in_array($subtag, $exclude, true)) {
                    $tags[$subtag] = Registry::elementFactory()->make($record_type . ':' . $subtag)->label();
                }
            }
        }

        // SOUR overwrites INDI:SOUR
        $include = ['REPO', 'SOUR', 'SUBN'];

        foreach ($include as $tag) {
            $tags[$tag] = Registry::elementFactory()->make($tag)->label();
        }

        uasort($tags, I18N::compare(...));

        return array_merge(
            ['' => I18N::translate('All facts and events')],
            $tags
        );
    }
}
