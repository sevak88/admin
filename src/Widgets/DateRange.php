<?php

namespace WebtopUs\Admin\Widgets;

use Carbon\CarbonImmutable;

/**
 * A period a widget can show, chosen by the viewer from the widget's list.
 *
 * Rolling ranges compare with the period just before them. Ranges to date compare
 * with the same part of the previous month, quarter or year, so the 10th of a
 * month is compared with the 10th of the month before.
 */
enum DateRange: string
{
    case Today = 'today';
    case Last7Days = '7d';
    case Last30Days = '30d';
    case Last90Days = '90d';
    case Last365Days = '365d';
    case MonthToDate = 'mtd';
    case QuarterToDate = 'qtd';
    case YearToDate = 'ytd';
    case AllTime = 'all';

    /**
     * Get the period this range covers, ending now.
     */
    public function period(?CarbonImmutable $now = null): Period
    {
        $now ??= CarbonImmutable::now();

        return match ($this) {
            self::Today => new Period($now->startOfDay(), $now, true),
            self::Last7Days => new Period($now->subDays(7), $now, true),
            self::Last30Days => new Period($now->subDays(30), $now, true),
            self::Last90Days => new Period($now->subDays(90), $now, true),
            self::Last365Days => new Period($now->subDays(365), $now, true),
            self::MonthToDate => new Period($now->startOfMonth(), $now, true),
            self::QuarterToDate => new Period($now->startOfQuarter(), $now, true),
            self::YearToDate => new Period($now->startOfYear(), $now, true),
            self::AllTime => new Period(null, $now, true),
        };
    }

    /**
     * Get the period this range is compared with, or null when it has none.
     */
    public function previousPeriod(?CarbonImmutable $now = null): ?Period
    {
        $now ??= CarbonImmutable::now();
        $current = $this->period($now);

        if ($current->start === null) {
            return null;
        }

        return match ($this) {
            self::Today => new Period($current->start->subDay(), $now->subDay()),
            self::MonthToDate => new Period($current->start->subMonthNoOverflow(), $now->subMonthNoOverflow()),
            self::QuarterToDate => new Period($current->start->subQuarterNoOverflow(), $now->subQuarterNoOverflow()),
            self::YearToDate => new Period($current->start->subYearNoOverflow(), $now->subYearNoOverflow()),
            self::Last7Days => new Period($current->start->subDays(7), $current->start),
            self::Last30Days => new Period($current->start->subDays(30), $current->start),
            self::Last90Days => new Period($current->start->subDays(90), $current->start),
            self::Last365Days => new Period($current->start->subDays(365), $current->start),
            self::AllTime => null,
        };
    }

    /**
     * Get the label key in lang/en/ui.php, such as range_7d.
     */
    public function labelKey(): string
    {
        return 'range_'.$this->value;
    }
}
