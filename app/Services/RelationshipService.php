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

use function array_merge;
use function array_reduce;
use function array_slice;
use function count;
use function sprintf;
use function str_contains;

/**
 * Names for relationships.
 */
class RelationshipService
{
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
     * Get relationship between two individuals in the gedcom.  This function
     * takes account of pending changes, so we can display names of newly added
     * relations.
     *
     * @return array<Individual|Family> An array of nodes on the relationship path
     */
    private function getCloseRelationship(Individual $individual1, Individual $individual2, int $maxlength = 4): array
    {
        if ($individual1 === $individual2) {
            return [$individual1];
        }

        // Only examine each individual once
        $visited = [
            $individual1->xref() => true,
        ];

        // Build paths out from the first individual
        $paths = [
            [$individual1],
        ];

        $family_members = [];

        // Accepted links are indexed; pending edits must be checked separately.
        $latest_changes = DB::query()
            ->select(DB::alias(DB::max('change_id'), 'latest_change_id'))
            ->from('change')
            ->whereEqual('gedcom_id', $individual1->tree()->id())
            ->whereEqual('status', ChangeStatus::Pending->value)
            ->groupBy('xref');

        $pending_records = Auth::isEditor($individual1->tree())
            ? DB::query()
                ->withCte('latest_changes', $latest_changes)
                ->from('change')
                ->join('latest_changes', ['latest_changes.latest_change_id' => 'change.change_id'])
                ->pluck('change.new_gedcom', 'change.xref')
            : [];

        // Loop over paths of length 1, 2, 3, ...
        while ($maxlength >= 0) {
            $maxlength--;

            foreach ($paths as $i => $path) {
                // Try each new relation from the end of the path
                $indi = $path[count($path) - 1];

                foreach ([$indi->childFamilies(AccessLevel::Hidden), $indi->spouseFamilies(AccessLevel::Hidden)] as $families) {
                    foreach ($families as $family) {
                        if (!isset($family_members[$family->xref()])) {
                            $family_members[$family->xref()] = ['FAMS' => [], 'FAMC' => []];
                            $xrefs = DB::query()
                                ->from('link')
                                ->whereEqual('l_file', $family->tree()->id())
                                ->whereEqual('l_to', $family->xref())
                                ->whereIn('l_type', ['FAMC', 'FAMS'])
                                ->pluck('l_from');

                            foreach ($pending_records as $xref => $gedcom) {
                                if (
                                    str_contains($gedcom, "\n1 FAMC @" . $family->xref() . '@') ||
                                    str_contains($gedcom, "\n1 FAMS @" . $family->xref() . '@')
                                ) {
                                    $xrefs[] = $xref;
                                }
                            }

                            foreach ($xrefs as $xref) {
                                $member = Registry::individualFactory()->make($xref, $family->tree());
                                if ($member instanceof Individual && $member->canShowName(AccessLevel::Hidden)) {
                                    $link = Relation::familyLink($member, $family);
                                    $family_members[$family->xref()][$link][$member->xref()] = $member;
                                }
                            }
                        }

                        foreach (['FAMS', 'FAMC'] as $link) {
                            foreach ($family_members[$family->xref()][$link] as $member) {
                                if (!isset($visited[$member->xref()])) {
                                    $new_path   = $path;
                                    $new_path[] = $family;
                                    $new_path[] = $member;
                                    if ($member === $individual2) {
                                        return $new_path;
                                    }

                                    $paths[]                   = $new_path;
                                    $visited[$member->xref()] = true;
                                }
                            }
                        }
                    }
                }
                unset($paths[$i]);
            }
        }

        return [];
    }

    /**
     * Find a close relationship when the path between the individuals is unknown.
     */
    public function getCloseRelationshipName(Individual $individual1, Individual $individual2): string
    {
        $path = $this->getCloseRelationship($individual1, $individual2);

        // No relationship found?
        if ($path === []) {
            return '';
        }

        return $this->nameFromPath($path, I18N::language());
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
