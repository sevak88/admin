<?php

namespace WebtopUs\Admin\Fields;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A timezone, stored as its identifier, such as Asia/Yerevan.
 */
class Timezone extends PresetSelect
{
    private bool $showsOffsets = false;

    /**
     * Get every timezone as identifier => label, such as for a SelectFilter.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        $timezones = DateTimeZone::listIdentifiers();

        return array_combine($timezones, array_map(fn (string $timezone): string => str_replace('_', ' ', $timezone), $timezones));
    }

    /**
     * Add each timezone's current offset to its label, such as Asia/Yerevan (UTC+04:00).
     */
    public function withOffsets(bool $showsOffsets = true): static
    {
        $this->showsOffsets = $showsOffsets;

        return $this;
    }

    protected function presetOptions(): array
    {
        $timezones = self::all();

        if (! $this->showsOffsets) {
            return $timezones;
        }

        $now = new DateTimeImmutable;

        foreach ($timezones as $timezone => $label) {
            $timezones[$timezone] = $label.' (UTC'.$now->setTimezone(new DateTimeZone($timezone))->format('P').')';
        }

        return $timezones;
    }
}
