<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * An int-backed enum with a label() method, to cover how Select::enum() names options.
 */
enum Priority: int
{
    case Low = 1;
    case VeryHigh = 3;

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Can wait',
            self::VeryHigh => 'Urgent',
        };
    }
}
