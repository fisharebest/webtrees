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

namespace Fisharebest\Webtrees\Services;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\LanguageInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Elements\PedigreeLinkageType;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Enums\Relation;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Relationship;

use function array_key_first;
use function array_merge;
use function array_reduce;
use function array_slice;
use function count;
use function end;
use function sprintf;
use function preg_match_all;

/**
 * Names for relationships.
 */
class RelationshipService
{
    /**
     * Visit immediate families before extending their paths by one more family.
     *
     * @return iterable<non-empty-list<Individual|Family>>
     */
    public function closeRelativePaths(Individual ...$individuals): iterable
    {
        return $this->getCloseRelationships($individuals, 2, null);
    }

    /**
     * Convert a relationship path into its component pieces; brother, wife, mother, daughter, etc.
     *
     * @param array<Individual|Family> $nodes Alternating list of Individual and Family objects
     *
     * @return array<Relation>
     */
    private function components(array $nodes): array
    {
        $pattern = [];

        $count = count($nodes);

        for ($i = 1; $i < $count; $i += 2) {
            $pattern[] = Relation::fromFamilyLinks($nodes[$i - 1], $nodes[$i], $nodes[$i + 1]);
        }

        return $pattern;
    }

    /**
     * Families in display order for the families tab and family navigator.
     *
     * @return list<array{
     *     path: array{Individual, Family}|array{Individual, Family, Individual, Family},
     *     label: string,
     *     type: 'FAMC'|'FAMS'
     * }>
     */
    public function familyGroups(Individual $individual): array
    {
        $parents  = $individual->childFamilies();
        $spouses  = $individual->spouseFamilies();
        $families = [];

        foreach ($parents as $family) {
            $families[] = [
                'path'  => [$individual, $family],
                'label' => $this->parentFamilyLabel($individual, $family),
                'type'  => 'FAMC',
            ];
        }

        foreach ($this->stepParentPaths($parents) as [$family, $parent, $step_family]) {
            $families[] = [
                'path'  => [$individual, $family, $parent, $step_family],
                'label' => $this->stepFamilyLabel($parent, $step_family),
                'type'  => 'FAMC',
            ];
        }

        foreach ($spouses as $family) {
            $families[] = [
                'path'  => [$individual, $family],
                'label' => $this->spouseFamilyLabel($individual, $family),
                'type'  => 'FAMS',
            ];
        }

        foreach ($this->stepChildPaths($individual, $spouses) as [$family, $spouse, $step_family]) {
            $families[] = [
                'path'  => [$individual, $family, $spouse, $step_family],
                'label' => $step_family->fullName(),
                'type'  => 'FAMS',
            ];
        }

        return $families;
    }

    /**
     * Find the shortest path to each relative, including pending changes.
     *
     * @param array<Individual> $individuals
     *
     * @return iterable<non-empty-list<Individual|Family>>
     */
    private function getCloseRelationships(array $individuals, int $steps, AccessLevel|null $access_level): iterable
    {
        if ($individuals === []) {
            return;
        }

        $tree     = $individuals[array_key_first($individuals)]->tree();
        $visited  = [];
        $families = [];
        $paths    = [];

        foreach ($individuals as $individual) {
            $visited[$individual->xref()] = true;
            $paths[]                      = [$individual];
        }

        // Accepted links are indexed; pending edits must be checked separately.
        $latest_changes = DB::query()
            ->select(DB::alias(DB::max('change_id'), 'latest_change_id'))
            ->from('change')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('status', ChangeStatus::Pending->value)
            ->groupBy('xref');

        $pending_records = Auth::isEditor($tree)
            ? DB::query()
                ->withCte('latest_changes', $latest_changes)
                ->from('change')
                ->join('latest_changes', ['latest_changes.latest_change_id' => 'change.change_id'])
                ->pluck('change.new_gedcom', 'change.xref')
            : [];

        $pending_links = [];
        foreach ($pending_records as $xref => $gedcom) {
            preg_match_all('/\n1 FAM[CS] @([^@]+)@/', $gedcom, $matches);
            foreach ($matches[1] as $family_xref) {
                $pending_links[$family_xref][] = (string) $xref;
            }
        }

        // Loop over paths of length 1, 2, 3, ...
        while ($steps > 0 && $paths !== []) {
            $steps--;

            foreach ($paths as $i => $path) {
                // Try each new relation from the end of the path
                $person = end($path);

                foreach ($person->childFamilies($access_level)->concat($person->spouseFamilies($access_level)) as $family) {
                    if (isset($families[$family->xref()]) || !$family->canShow($access_level)) {
                        continue;
                    }

                    $families[$family->xref()] = true;
                    $members = ['INDI:FAMS' => [], 'INDI:FAMC' => []];
                    $xrefs   = DB::query()
                        ->from('link')
                        ->whereEqual('l_file', $tree->id())
                        ->whereEqual('l_to', $family->xref())
                        ->whereIn('l_type', ['FAMC', 'FAMS'])
                        ->pluck('l_from');

                    foreach ([...$xrefs, ...($pending_links[$family->xref()] ?? [])] as $xref) {
                        if (isset($visited[$xref])) {
                            continue;
                        }

                        $member = Registry::individualFactory()->make($xref, $tree);
                        if (!$member instanceof Individual || !$member->canShow($access_level)) {
                            continue;
                        }

                        $link = $member->facts(['FAMC', 'FAMS'], false, $access_level)
                            ->first(static fn (Fact $fact): bool => $fact->value() === '@' . $family->xref() . '@');
                        if ($link !== null) {
                            $members[$link->tag()][] = $member;
                            $visited[$xref]          = true;
                        }
                    }

                    foreach ([...$members['INDI:FAMS'], ...$members['INDI:FAMC']] as $member) {
                        $new_path = [...$path, $family, $member];
                        yield $new_path;
                        $paths[] = $new_path;
                    }
                }
                unset($paths[$i]);
            }
        }
    }

    /**
     * Find a close relationship when the path between the individuals is unknown.
     */
    public function getCloseRelationshipName(Individual $individual1, Individual $individual2): string
    {
        if ($individual1 === $individual2) {
            return $this->reflexivePronoun($individual1);
        }

        foreach ($this->getCloseRelationships([$individual1], 5, AccessLevel::Hidden) as $path) {
            if (end($path) === $individual2) {
                return $this->nameFromPath($path, I18N::language());
            }
        }

        return '';
    }

    /**
     * @param array<Individual|Family> $nodes
     * @param array<Relation>          $pattern
     * @param array<Relationship>      $relationships
     *
     * @return array<array{string,string}>
     */
    protected function matchRelationships(array $nodes, array $pattern, array $relationships): array
    {
        $count = count($pattern);

        // Look for the longest matchable series of components
        for ($length = $count; $length > 0; $length--) {
            for ($start = $count - $length; $start >= 0; $start--) {
                foreach ($relationships as $relationship) {
                    $path_slice    = array_slice($nodes, $start * 2, $length * 2 + 1);
                    $pattern_slice = array_slice($pattern, $start, $length);
                    $result        = $relationship->match($path_slice, $pattern_slice);

                    if ($result !== null) {
                        $nodes_before   = array_slice($nodes, 0, $start * 2 + 1);
                        $pattern_before = array_slice($pattern, 0, $start);
                        $result_before  = $this->matchRelationships($nodes_before, $pattern_before, $relationships);

                        $nodes_after   = array_slice($nodes, ($start + $length) * 2);
                        $pattern_after = array_slice($pattern, $start + $length);
                        $result_after  = $this->matchRelationships($nodes_after, $pattern_after, $relationships);

                        return array_merge($result_before, [$result], $result_after);
                    }
                }
            }
        }

        return [];
    }

    /**
     * @param array<Individual|Family> $nodes
     */
    public function nameFromPath(array $nodes, LanguageInterface $language): string
    {
        // The relationship matching algorithm could be used for this, but it is more efficient to check it here.
        if (count($nodes) === 1) {
            return $this->reflexivePronoun($nodes[0]);
        }

        // The relationship definitions for the language.
        $relationships = $language->relationships();

        // We don't strictly need this, as all the information is contained in the nodes.
        // But it gives us simpler code and better performance.
        $pattern = $this->components($nodes);

        // Match the relationship, using a longest-substring algorithm.
        $relationships = $this->matchRelationships($nodes, $pattern, $relationships);

        // Reduce the genitive-nominative chain to a single string.
        return array_reduce($relationships, static fn (array $carry, array $item): array => [sprintf($carry[1], $item[0]), sprintf($carry[1], $item[1])], ['', '%s'])[0];
    }

    private function parentFamilyLabel(Individual $individual, Family $family): string
    {
        $fact = $individual->facts(['FAMC'])->first(static fn (Fact $fact): bool => $fact->target() === $family);

        return match ($fact?->attribute('PEDI')) {
            PedigreeLinkageType::VALUE_ADOPTED => I18N::translate('Family with adoptive parents'),
            PedigreeLinkageType::VALUE_FOSTER  => I18N::translate('Family with foster parents'),
            /* I18N: “sealing” is a Mormon ceremony. */
            PedigreeLinkageType::VALUE_SEALING => I18N::translate('Family with sealing parents'),
            /* I18N: “rada” is an Arabic word, pronounced “ra DAH”. It is child-to-parent pedigree, established by wet-nursing. */
            PedigreeLinkageType::VALUE_RADA    => I18N::translate('Family with rada parents'),
            default                            => I18N::translate('Family with parents'),
        };
    }

    protected function reflexivePronoun(Individual $individual): string
    {
        return match ($individual->sex()) {
            Sex::Male   => I18N::translate('himself'),
            Sex::Female => I18N::translate('herself'),
            default     => I18N::translate('themself'),
        };
    }

    private function spouseFamilyLabel(Individual $individual, Family $family): string
    {
        $spouse = $family->spouse($individual);

        /* I18N: %s is the spouse name */
        return $spouse === null ? $family->fullName() : I18N::translate('Family with %s', $spouse->fullName());
    }

    /**
     * @param Collection<Family> $spouses
     *
     * @return array<array{Family, Individual, Family}>
     */
    private function stepChildPaths(Individual $individual, Collection $spouses): array
    {
        $paths = [];

        foreach ($spouses as $family) {
            $spouse = $family->spouse($individual);
            if ($spouse === null) {
                continue;
            }

            foreach ($spouse->spouseFamilies() as $step_family) {
                if (!$spouses->contains($step_family)) {
                    $paths[$step_family->xref()] = [$family, $spouse, $step_family];
                }
            }
        }

        return $paths;
    }

    private function stepFamilyLabel(Individual $parent, Family $step_family): string
    {
        $spouse = $step_family->spouse($parent);

        if ($parent->sex() === Sex::Male) {
            return $spouse === null
                ? I18N::translate('Father’s family with an unknown individual')
                /* I18N: A step-family. %s is an individual’s name */
                : I18N::translate('Father’s family with %s', $spouse->fullName());
        }

        return $spouse === null
            ? I18N::translate('Mother’s family with an unknown individual')
            /* I18N: A step-family. %s is an individual’s name */
            : I18N::translate('Mother’s family with %s', $spouse->fullName());
    }

    /**
     * @param Collection<Family> $parents
     *
     * @return array<array{Family, Individual, Family}>
     */
    public function stepParentPaths(Collection $parents): array
    {
        $paths = [];

        foreach ($parents as $family) {
            foreach ($family->spouses() as $parent) {
                foreach ($parent->spouseFamilies() as $step_family) {
                    if (!$parents->contains($step_family)) {
                        $paths[$step_family->xref()] = [$family, $parent, $step_family];
                    }
                }
            }
        }

        return $paths;
    }
}
