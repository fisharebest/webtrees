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

namespace Fisharebest\Webtrees;

use Fisharebest\Webtrees\Enums\DateType;

use function max;
use function view;

/**
 * The difference between two GEDCOM dates, with support for date ranges.
 */
readonly class Age
{
    private int $min_years;

    private int $max_years;

    private int $max_months;

    private int $max_days;

    private int $total_days;

    private bool $is_valid;

    private bool $is_zero;

    public function __construct(Date $birth_date, Date $event_date)
    {
        $this->is_valid =
            $birth_date->isOK() &&
            $event_date->isOK() &&
            $birth_date->type !== DateType::Before &&
            $birth_date->type !== DateType::After &&
            $event_date->type !== DateType::Before &&
            $event_date->type !== DateType::After;

        if (!$this->is_valid) {
            $this->min_years = -1;
            $this->max_years = $this->max_months = $this->max_days = -1;
            $this->total_days = -1;
            $this->is_zero    = false;

            return;
        }

        $earliest_birth = $birth_date->minimumDate();
        $latest_birth   = $birth_date->maximumDate();
        $earliest_event = $event_date->minimumDate();
        $latest_event   = $event_date->maximumDate();

        $minimum = $latest_birth->ageDifference($earliest_event);
        $maximum = $earliest_birth->ageDifference($latest_event);

        // Only report units known for both endpoints of each date.
        $has_month = $earliest_birth->month() !== 0 && $latest_birth->month() !== 0 &&
            $earliest_event->month() !== 0 && $latest_event->month() !== 0;
        $has_day   = $earliest_birth->day() !== 0 && $latest_birth->day() !== 0 &&
            $earliest_event->day() !== 0 && $latest_event->day() !== 0;

        $this->min_years  = $minimum[0];
        $this->max_years  = $maximum[0];
        $this->max_months = $has_month ? $maximum[1] : 0;
        $this->max_days   = $has_day ? $maximum[2] : 0;
        $this->total_days = $latest_event->minimumJulianDay() - $earliest_birth->minimumJulianDay();

        // Overlapping dates do not establish that the event occurred on the day of birth.
        $this->is_zero = $has_day && $minimum === [0, 0, 0] && $maximum === [0, 0, 0];
    }

    /**
     * How many days between two events?
     * If either date is invalid return -1.
     */
    public function ageDays(): int
    {
        return $this->total_days;
    }

    /**
     * How many years between two events?
     * Return -1 for invalid dates.
     */
    public function ageYears(): int
    {
        return $this->max_years;
    }

    /**
     * How many years between two events, as a localized string?
     * Shows a warning icon for negative or implausible ages.
     */
    public function ageYearsString(): string
    {
        return $this->withWarningIfImplausible($this->anniversaryYearsString());
    }

    /**
     * How many years since an event, as a localized string?
     * Shows a warning icon for future events.  Large values are normal for anniversaries.
     */
    public function anniversaryYearsString(): string
    {
        if (!$this->is_valid) {
            return '';
        }

        if ($this->max_years < 0) {
            return view('icons/warning');
        }

        return I18N::number($this->max_years);
    }

    /**
     * Format elapsed time without applying a human lifespan limit.
     */
    public function durationString(): string
    {
        if (!$this->is_valid) {
            return '';
        }

        if ($this->max_years < 0) {
            return view('icons/warning');
        }

        $minimum = max(0, $this->min_years);

        if ($minimum !== $this->max_years) {
            /* I18N: plural form is based on the second year */
            return I18N::plural('%s–%s year', '%s–%s years', $this->max_years, I18N::number($minimum), I18N::number($this->max_years));
        }

        if ($this->max_years > 0) {
            return I18N::plural('%s year', '%s years', $this->max_years, I18N::number($this->max_years));
        }

        if ($this->max_months > 0) {
            return I18N::plural('%s month', '%s months', $this->max_months, I18N::number($this->max_months));
        }

        if ($this->max_days > 0 || $this->is_zero) {
            return I18N::plural('%s day', '%s days', $this->max_days, I18N::number($this->max_days));
        }

        return I18N::number(0);
    }

    /**
     * Can we calculate an age from these dates?
     */
    public function isValid(): bool
    {
        return $this->is_valid;
    }

    /**
     * Did the event occur on the exact day of birth?
     */
    public function isZero(): bool
    {
        return $this->is_zero;
    }

    /**
     * Show an age such as "43–47 years", "8 months" or "20 days".
     */
    public function toString(): string
    {
        return $this->withWarningIfImplausible($this->durationString());
    }

    /**
     * Append a warning icon if the age is implausibly large.
     */
    private function withWarningIfImplausible(string $age): string
    {
        if ($this->max_years > 120) {
            return $age . ' ' . view('icons/warning');
        }

        return $age;
    }
}
