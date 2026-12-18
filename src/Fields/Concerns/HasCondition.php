<?php

namespace WebtopUs\Admin\Fields\Concerns;

use InvalidArgumentException;
use WebtopUs\Admin\Fields\Condition;

/**
 * Shows something only while other fields' values pass a condition.
 */
trait HasCondition
{
    protected ?Condition $visibilityCondition = null;

    /**
     * Show the field only while another field has the given value, or one of a list of values.
     *
     * Pass a Condition to test several fields or other comparisons. Calling it
     * again adds a condition, and every one must pass. A hidden field is not
     * validated or written, so its stored value is kept unless clearWhenHidden()
     * is set. List and detail pages leave out the value for records where it is
     * hidden. On a section or columns it hides every field inside.
     *
     * @throws InvalidArgumentException When a field name is given without a value.
     */
    public function showWhen(Condition|string $attributeOrCondition, mixed $value = null): static
    {
        if (is_string($attributeOrCondition) && func_num_args() < 2) {
            throw new InvalidArgumentException("showWhen('{$attributeOrCondition}') needs a value to compare with. Use showWhenFilled() to test for any value.");
        }

        return $this->addVisibilityCondition(
            $attributeOrCondition instanceof Condition ? $attributeOrCondition : Condition::equals($attributeOrCondition, $value),
        );
    }

    /**
     * Hide the field while another field has the given value, or one of a list of values.
     *
     * @throws InvalidArgumentException When a field name is given without a value.
     */
    public function hideWhen(Condition|string $attributeOrCondition, mixed $value = null): static
    {
        if (is_string($attributeOrCondition) && func_num_args() < 2) {
            throw new InvalidArgumentException("hideWhen('{$attributeOrCondition}') needs a value to compare with. Use showWhen(Condition::blank('{$attributeOrCondition}')) to test for no value.");
        }

        return $this->addVisibilityCondition(Condition::not(
            $attributeOrCondition instanceof Condition ? $attributeOrCondition : Condition::equals($attributeOrCondition, $value),
        ));
    }

    /**
     * Show the field only while another field has a value.
     */
    public function showWhenFilled(string $attribute): static
    {
        return $this->addVisibilityCondition(Condition::filled($attribute));
    }

    /**
     * Get the condition that decides whether it shows, or null when it always does.
     */
    public function visibilityCondition(): ?Condition
    {
        return $this->visibilityCondition;
    }

    protected function addVisibilityCondition(Condition $condition): static
    {
        $this->visibilityCondition = $this->visibilityCondition === null
            ? $condition
            : Condition::all($this->visibilityCondition, $condition);

        return $this;
    }
}
