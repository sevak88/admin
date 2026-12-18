<?php

namespace WebtopUs\Admin\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Refuses the end of a date range before its start, both in one sortable format.
 *
 * Laravel's after_or_equal cannot compare with a start that is not text, and
 * fails with a server error on some versions when a request sends a list.
 *
 * @internal
 */
final class NotBeforeStart implements DataAwareRule, ValidationRule
{
    /** @var array<array-key, mixed> */
    private array $data = [];

    public function __construct(private readonly string $startPath, private readonly string $startName) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $start = Arr::get($this->data, $this->startPath);

        if (is_string($value) && is_string($start) && $value < $start) {
            $fail('validation.after_or_equal')->translate(['date' => $this->startName]);
        }
    }
}
