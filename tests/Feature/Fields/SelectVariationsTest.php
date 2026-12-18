<?php

use Illuminate\Support\Facades\Validator;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Tests\Fixtures\Priority;
use WebtopUs\Admin\Tests\Fixtures\ProductStatus;

it('uses the dropdown unless another display is chosen', function () {
    expect(Select::make('Size')->options(['s' => 'Small'])->meta())
        ->toMatchArray(['display' => 'dropdown', 'inline' => false, 'multiple' => false]);
});

it('tells the frontend which display to use', function (Closure $configure, string $display, bool $isMultiple) {
    $meta = $configure(Select::make('Size')->options(['s' => 'Small', 'l' => 'Large']))->meta();

    expect($meta['display'])->toBe($display)
        ->and($meta['multiple'])->toBe($isMultiple);
})->with([
    'radio' => [fn (Select $select): Select => $select->radio(), 'radio', false],
    'checkboxes' => [fn (Select $select): Select => $select->checkboxes(), 'checkboxes', true],
    'buttons' => [fn (Select $select): Select => $select->buttons(), 'buttons', false],
    'multiple buttons' => [fn (Select $select): Select => $select->buttons()->multiple(), 'buttons', true],
]);

it('starts checkboxes with no choices, like any multiple select', function () {
    expect(Select::make('Tags')->options(['a' => 'A'])->checkboxes()->toDefinition()['default'])->toBe([]);
});

it('refuses displays that cannot hold the number of choices', function (Closure $configure, string $message) {
    $configure(Select::make('Size')->options(['s' => 'Small']))->meta();
})->with([
    'radio with several choices' => [fn (Select $select): Select => $select->multiple()->radio(), 'checkboxes() or buttons()'],
    'checkboxes with one choice' => [fn (Select $select): Select => $select->checkboxes()->multiple(false), 'radio() or buttons()'],
])->throws(LogicException::class);

it('lays out radios and checkboxes in a row when inline', function () {
    expect(Select::make('Size')->options(['s' => 'Small'])->radio()->inline()->meta()['inline'])->toBeTrue();
});

it('sends a description and a badge colour with each option, or null', function () {
    $meta = Select::make('Plan')
        ->options(['free' => 'Free', 'pro' => 'Pro'])
        ->radio()
        ->descriptions(['pro' => 'Everything in Free, plus exports.'])
        ->badges(['free' => 'gray', 'pro' => 'purple'])
        ->meta();

    expect($meta['options'])->toBe([
        ['value' => 'free', 'label' => 'Free', 'description' => null, 'color' => 'gray'],
        ['value' => 'pro', 'label' => 'Pro', 'description' => 'Everything in Free, plus exports.', 'color' => 'purple'],
    ]);
});

it('reads descriptions from a closure', function () {
    $meta = Select::make('Plan')->options(['pro' => 'Pro'])->descriptions(fn (): array => ['pro' => 'Paid'])->meta();

    expect($meta['options'][0]['description'])->toBe('Paid');
});

it('refuses a badge colour outside the palette', function () {
    Select::make('Status')->options(['a' => 'A'])->badges(['a' => 'pink']);
})->throws(InvalidArgumentException::class, 'pink');

it('builds options from a backed enum, naming cases as words', function () {
    expect(Select::make('Status')->enum(ProductStatus::class)->meta()['options'])->toBe([
        ['value' => 'draft', 'label' => 'Draft', 'description' => null, 'color' => null],
        ['value' => 'live', 'label' => 'Live', 'description' => null, 'color' => null],
    ]);
});

it('uses the enum label method when there is one', function () {
    $options = Select::make('Priority')->enum(Priority::class)->meta()['options'];

    expect(array_column($options, 'label', 'value'))->toBe([1 => 'Can wait', 3 => 'Urgent']);
});

it('validates against the enum values', function () {
    $rules = Select::make('Status')->enum(ProductStatus::class)->validationRules(FieldContext::Create);

    expect(Validator::make(['status' => 'live'], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['status' => 'gone'], $rules)->passes())->toBeFalse();
});

it('refuses a class that is not a backed enum', function () {
    Select::make('Status')->enum(stdClass::class);
})->throws(InvalidArgumentException::class, 'backed enum');
