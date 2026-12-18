<?php

namespace App\Admin\Fields;

use WebtopUs\Admin\Fields\Field;

/**
 * A rating from one star up to max(), shown as stars on lists, record pages and forms.
 */
class StarRating extends Field
{
    private int $max = 5;

    /**
     * The number of stars, 5 by default.
     */
    public function max(int $max): static
    {
        $this->max = max(1, $max);

        return $this;
    }

    /**
     * The component in resources/admin/fields/StarRatingField.vue, registered by its file name.
     */
    public function component(): string
    {
        return 'star-rating';
    }

    /**
     * The number of stars, and the words the component shows, translated here because components cannot read language files.
     *
     * @return array{max: int, labels: array{rating: string, star: string, clear: string}}
     */
    public function meta(): array
    {
        return [
            'max' => $this->max,
            'labels' => [
                'rating' => __(':count of :max stars'),
                'star' => __('Rate :count of :max'),
                'clear' => __('Clear rating'),
            ],
        ];
    }

    /**
     * Whole stars from 1 to max().
     *
     * @return array<int, mixed>
     */
    protected function typeRules(): array
    {
        return ['integer', 'between:1,'.$this->max];
    }
}
