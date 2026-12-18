<?php

namespace WebtopUs\Admin\Widgets;

/**
 * The percentage change between two numbers, as widgets report it.
 */
final class Change
{
    /**
     * Get the change from the previous value to the current one, rounded to 1 place.
     *
     * It is null when either value is missing, or the previous value is zero, because
     * a change from nothing has no meaningful percentage.
     */
    public static function between(int|float|null $value, int|float|null $previous): ?float
    {
        if ($value === null || $previous === null || (float) $previous === 0.0) {
            return null;
        }

        return round(($value - $previous) / abs($previous) * 100, 1);
    }
}
