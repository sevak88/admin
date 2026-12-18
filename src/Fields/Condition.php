<?php

namespace WebtopUs\Admin\Fields;

use BackedEnum;
use Closure;
use InvalidArgumentException;

/**
 * A test on other fields' values, which decides whether a field shows.
 *
 * Conditions are data, not closures, so the form can test them in the browser
 * on every change, and the server tests the same definition when saving.
 * `resources/js/lib/conditions.ts` must compare values exactly as this class does.
 *
 * @phpstan-type ConditionValue string|int|float|bool
 */
final class Condition
{
    /**
     * @param  'compare'|'all'|'any'|'not'  $type
     * @param  ConditionValue|list<ConditionValue>|null  $value
     * @param  list<Condition>  $conditions
     */
    private function __construct(
        private readonly string $type,
        private readonly ?string $attribute = null,
        private readonly ?ConditionOperator $operator = null,
        private readonly string|int|float|bool|array|null $value = null,
        private readonly array $conditions = [],
    ) {}

    /**
     * Pass when the field's value equals the given one, or is one of the given list.
     *
     * A list value, such as a multiple select, passes when it contains the value.
     */
    public static function equals(string $attribute, mixed $value): self
    {
        if (is_array($value)) {
            return self::in($attribute, $value);
        }

        return new self('compare', $attribute, ConditionOperator::Equals, self::normalizeValue($value, $attribute));
    }

    public static function notEquals(string $attribute, mixed $value): self
    {
        if (is_array($value)) {
            return self::notIn($attribute, $value);
        }

        return new self('compare', $attribute, ConditionOperator::NotEquals, self::normalizeValue($value, $attribute));
    }

    /**
     * @param  array<int, mixed>  $values
     */
    public static function in(string $attribute, array $values): self
    {
        return new self('compare', $attribute, ConditionOperator::In, self::normalizeValues($values, $attribute));
    }

    /**
     * @param  array<int, mixed>  $values
     */
    public static function notIn(string $attribute, array $values): self
    {
        return new self('compare', $attribute, ConditionOperator::NotIn, self::normalizeValues($values, $attribute));
    }

    /**
     * Pass when the field has a value: not null, an empty string, false or an empty list.
     */
    public static function filled(string $attribute): self
    {
        return new self('compare', $attribute, ConditionOperator::Filled);
    }

    /**
     * Pass when the field has no value: null, an empty string, false or an empty list.
     */
    public static function blank(string $attribute): self
    {
        return new self('compare', $attribute, ConditionOperator::Blank);
    }

    /**
     * Pass when the field holds a number greater than the given one. A value that is not a number fails.
     */
    public static function greaterThan(string $attribute, int|float $number): self
    {
        return new self('compare', $attribute, ConditionOperator::GreaterThan, $number);
    }

    /**
     * Pass when the field holds a number less than the given one. A value that is not a number fails.
     */
    public static function lessThan(string $attribute, int|float $number): self
    {
        return new self('compare', $attribute, ConditionOperator::LessThan, $number);
    }

    /**
     * Pass when every condition passes.
     */
    public static function all(self ...$conditions): self
    {
        return self::group('all', $conditions);
    }

    /**
     * Pass when at least one condition passes.
     */
    public static function any(self ...$conditions): self
    {
        return self::group('any', $conditions);
    }

    /**
     * Pass when the condition fails.
     */
    public static function not(self $condition): self
    {
        return new self('not', conditions: [$condition]);
    }

    /**
     * Get the attributes of the fields this condition reads, without repeats.
     *
     * @return list<string>
     */
    public function attributes(): array
    {
        if ($this->type === 'compare') {
            return [(string) $this->attribute];
        }

        return array_values(array_unique(array_merge(
            ...array_map(fn (self $condition): array => $condition->attributes(), $this->conditions),
        )));
    }

    /**
     * Test the condition with the value of each field it reads.
     *
     * @param  Closure(string): mixed  $valueOf  Gets a field's value by its attribute.
     */
    public function passes(Closure $valueOf): bool
    {
        return match ($this->type) {
            'all' => array_all($this->conditions, fn (self $condition): bool => $condition->passes($valueOf)),
            'any' => array_any($this->conditions, fn (self $condition): bool => $condition->passes($valueOf)),
            'not' => ! $this->conditions[0]->passes($valueOf),
            default => $this->compare($valueOf((string) $this->attribute)),
        };
    }

    /**
     * Get the condition as the frontend reads it: `{attribute, operator, value}`, `{all: [...]}`, `{any: [...]}` or `{not: {...}}`.
     *
     * @return array<string, mixed>
     */
    public function toDefinition(): array
    {
        return match ($this->type) {
            'all', 'any' => [$this->type => array_map(fn (self $condition): array => $condition->toDefinition(), $this->conditions)],
            'not' => ['not' => $this->conditions[0]->toDefinition()],
            default => [
                'attribute' => (string) $this->attribute,
                'operator' => $this->operator?->value,
                'value' => $this->value,
            ],
        };
    }

    private function compare(mixed $actual): bool
    {
        $expected = $this->value;

        return match ($this->operator) {
            ConditionOperator::Filled => self::isFilled($actual),
            ConditionOperator::Blank => ! self::isFilled($actual),
            ConditionOperator::Equals => self::matches($actual, $expected),
            ConditionOperator::NotEquals => ! self::matches($actual, $expected),
            ConditionOperator::In => is_array($expected) && array_any($expected, fn (mixed $option): bool => self::matches($actual, $option)),
            ConditionOperator::NotIn => ! is_array($expected) || ! array_any($expected, fn (mixed $option): bool => self::matches($actual, $option)),
            ConditionOperator::GreaterThan => self::isNumber($actual) && self::isNumber($expected) && (float) $actual > (float) $expected,
            ConditionOperator::LessThan => self::isNumber($actual) && self::isNumber($expected) && (float) $actual < (float) $expected,
            null => false,
        };
    }

    private static function isFilled(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== false && $value !== [];
    }

    /**
     * Compare loosely, as values arrive from a form: `"1"` matches `true` and `1`, and `"5"` matches `5`.
     */
    private static function matches(mixed $actual, mixed $expected): bool
    {
        if (is_array($actual)) {
            return array_is_list($actual) && array_any($actual, fn (mixed $item): bool => ! is_array($item) && self::matches($item, $expected));
        }

        if (is_bool($expected)) {
            return self::isTrue($actual) === $expected;
        }

        if (is_bool($actual)) {
            return $actual === self::isTrue($expected);
        }

        if (self::isNumber($actual) && self::isNumber($expected)) {
            return (float) $actual === (float) $expected;
        }

        if (! is_scalar($actual) && $actual !== null) {
            return false;
        }

        return (string) $actual === (string) $expected;
    }

    private static function isTrue(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    /**
     * A number, or a string holding a decimal number, as the frontend's check accepts.
     */
    private static function isNumber(mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value);
        }

        return is_string($value) && preg_match('/^\s*[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?\s*$/', $value) === 1;
    }

    /**
     * @param  array<array-key, Condition>  $conditions
     */
    private static function group(string $type, array $conditions): self
    {
        if ($conditions === []) {
            throw new InvalidArgumentException("Condition::{$type}() needs at least one condition.");
        }

        return new self($type === 'all' ? 'all' : 'any', conditions: array_values($conditions));
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<ConditionValue>
     */
    private static function normalizeValues(array $values, string $attribute): array
    {
        if ($values === []) {
            throw new InvalidArgumentException("The condition on [{$attribute}] needs at least one value.");
        }

        return array_values(array_map(fn (mixed $value): string|int|float|bool => self::normalizeValue($value, $attribute), $values));
    }

    /**
     * @return ConditionValue
     */
    private static function normalizeValue(mixed $value, string $attribute): string|int|float|bool
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        throw new InvalidArgumentException("The condition on [{$attribute}] compares with a string, number, boolean or backed enum. Use Condition::filled() or blank() to test for a value.");
    }
}
