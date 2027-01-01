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

namespace Fisharebest\Webtrees\Enums;

use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Individual;
use UnexpectedValueException;

use function sprintf;

/**
 * The basic components of a relationship path.
 */
enum Relation
{
    case Sister;
    case Brother;
    case Sibling;
    case Mother;
    case Father;
    case Parent;
    case Daughter;
    case Son;
    case Child;
    case Wife;
    case Husband;
    case Spouse;

    /**
     * Determine the relationship between two family members.
     */
    public static function fromFamilyLinks(Individual $individual1, Family $family, Individual $individual2): self
    {
        $link1 = self::familyLink($individual1, $family);
        $link2 = self::familyLink($individual2, $family);

        if ($link1 === 'FAMC') {
            if ($link2 === 'FAMC') {
                return match ($individual2->sex()) {
                    Sex::Female => self::Sister,
                    Sex::Male   => self::Brother,
                    default     => self::Sibling,
                };
            }

            return match ($individual2->sex()) {
                Sex::Female => self::Mother,
                Sex::Male   => self::Father,
                default     => self::Parent,
            };
        }

        if ($link2 === 'FAMC') {
            return match ($individual2->sex()) {
                Sex::Female => self::Daughter,
                Sex::Male   => self::Son,
                default     => self::Child,
            };
        }

        return match ($individual2->sex()) {
            Sex::Female => self::Wife,
            Sex::Male   => self::Husband,
            default     => self::Spouse,
        };
    }

    /**
     * The role of an individual in a family, either FAMC or FAMS.
     */
    public static function familyLink(Individual $individual, Family $family): string
    {
        $fact = $individual->facts(['FAMC', 'FAMS'], false, AccessLevel::Hidden)
            ->first(static fn (Fact $fact): bool => $fact->value() === '@' . $family->xref() . '@');

        if ($fact !== null) {
            return $fact->tag() === 'INDI:FAMC' ? 'FAMC' : 'FAMS';
        }

        // The family record can list members who do not link back to it.
        $fact = $family->facts(['HUSB', 'WIFE', 'CHIL'], false, AccessLevel::Hidden)
            ->first(static fn (Fact $fact): bool => $fact->value() === '@' . $individual->xref() . '@');

        // Shouldn't happen, as we use the links in one of the two records to find the other.
        if ($fact === null) {
            throw new UnexpectedValueException(sprintf(
                'Individual %s has no FAMC/FAMS link to family %s.',
                $individual->xref(),
                $family->xref(),
            ));
        }

        return $fact->tag() === 'FAM:CHIL' ? 'FAMC' : 'FAMS';
    }
}
