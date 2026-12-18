<?php

namespace WebtopUs\Admin\Widgets;

use Carbon\CarbonImmutable;
use LogicException;

/**
 * The step between the points of a trend chart.
 *
 * Each point is keyed by the start of its step, as text the database and PHP produce alike:
 * 2026-11-07 14:00:00 for hours, and 2026-11-07 for days, weeks and months. Weeks start on Monday.
 */
enum TrendUnit: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    /** Drivers the bucket SQL is written for. Other databases need a value() callback. */
    public const DRIVERS = ['sqlite', 'mysql', 'mariadb', 'pgsql'];

    /**
     * The unit a range shows by default, so each chart has a readable number of points.
     */
    public static function forRange(DateRange $range): self
    {
        return match ($range) {
            DateRange::Today => self::Hour,
            DateRange::Last7Days, DateRange::Last30Days, DateRange::MonthToDate => self::Day,
            DateRange::Last90Days, DateRange::QuarterToDate => self::Week,
            DateRange::Last365Days, DateRange::YearToDate, DateRange::AllTime => self::Month,
        };
    }

    /**
     * The next larger unit, used when a chart would have too many points.
     */
    public function larger(): ?self
    {
        return match ($this) {
            self::Hour => self::Day,
            self::Day => self::Week,
            self::Week => self::Month,
            self::Month => null,
        };
    }

    public function startOf(CarbonImmutable $moment): CarbonImmutable
    {
        return match ($this) {
            self::Hour => $moment->startOfHour(),
            self::Day => $moment->startOfDay(),
            self::Week => $moment->startOfWeek(CarbonImmutable::MONDAY),
            self::Month => $moment->startOfMonth(),
        };
    }

    public function next(CarbonImmutable $moment): CarbonImmutable
    {
        return match ($this) {
            self::Hour => $moment->addHour(),
            self::Day => $moment->addDay(),
            self::Week => $moment->addWeek(),
            self::Month => $moment->addMonthNoOverflow(),
        };
    }

    /**
     * The key of the point a moment falls in.
     */
    public function key(CarbonImmutable $moment): string
    {
        return $this->startOf($moment)->format($this === self::Hour ? 'Y-m-d H:00:00' : 'Y-m-d');
    }

    /**
     * SQL that turns a quoted date column into the key of its point.
     *
     * @throws LogicException For a database driver outside DRIVERS.
     */
    public function sql(string $driver, string $column): string
    {
        return match ($driver) {
            'sqlite' => match ($this) {
                self::Hour => "strftime('%Y-%m-%d %H:00:00', {$column})",
                self::Day => "strftime('%Y-%m-%d', {$column})",
                // weekday 0 moves to the coming Sunday, or stays on one, so six days back is that week's Monday.
                self::Week => "strftime('%Y-%m-%d', {$column}, 'weekday 0', '-6 days')",
                self::Month => "strftime('%Y-%m-01', {$column})",
            },
            'mysql', 'mariadb' => match ($this) {
                self::Hour => "DATE_FORMAT({$column}, '%Y-%m-%d %H:00:00')",
                self::Day => "DATE_FORMAT({$column}, '%Y-%m-%d')",
                self::Week => "DATE_FORMAT(DATE_SUB({$column}, INTERVAL WEEKDAY({$column}) DAY), '%Y-%m-%d')",
                self::Month => "DATE_FORMAT({$column}, '%Y-%m-01')",
            },
            'pgsql' => match ($this) {
                self::Hour => "to_char(date_trunc('hour', {$column}), 'YYYY-MM-DD HH24:00:00')",
                self::Day => "to_char({$column}, 'YYYY-MM-DD')",
                self::Week => "to_char(date_trunc('week', {$column}), 'YYYY-MM-DD')",
                self::Month => "to_char({$column}, 'YYYY-MM-01')",
            },
            default => throw new LogicException("Trends cannot group dates on the [{$driver}] database. Use value() to compute the points."),
        };
    }
}
