# Forms

Full guides: [Form layout and list columns](https://admin.webtop.us/docs/fields/layout.html), [Fields that react](https://admin.webtop.us/docs/fields/conditional.html), [Translatable fields](https://admin.webtop.us/docs/fields/translatable.html).

Layout, conditions and dependencies never change what is saved: validation and saving always read one flat list of the resource's fields.

## Tabs

```php
public function fields(): array
{
    return [
        Text::make('Title'),
        Tab::make('Content', [Textarea::make('Body')]),
        Tab::make('Search engines', [Text::make('Meta Title')])->key('seo'),
    ];
}
```

Fields outside any tab form the first, General tab. Tabs cannot be nested and have no conditions. The detail page shows each tab as a section.

## Sections, columns, headings and notes

```php
Section::make('Contact', [
    Text::make('Name'),
    Columns::make([Email::make('Email'), Phone::make('Phone')]),
    Note::make('Wholesale customers get an invoice.')->tone('info')->showWhenFilled('company'),
])->description('How to reach them.')->collapsed(),
Heading::make('Totals')->description('With VAT.'),
```

| Element | Holds | Options |
| --- | --- | --- |
| `Tab` | Fields and any element below | `key()` |
| `Section` | Fields, `Columns`, `Heading`, `Note` | `description()`, `collapsible()`, `collapsed()` |
| `Columns` | Fields only, 2 to 4 per row | `columns(int)` |
| `Heading` | Nothing | `description()` |
| `Note` | Nothing: plain text | `tone()`: `info`, `success`, `warning` or `danger` |

- Sections cannot be nested. Elements can take `showWhen()` like fields, which hides every field inside them.
- Sections also show on the detail page. Columns, headings and notes are for the form only. Lists ignore layout.
- An attribute may appear only once in the whole form.
- `WebtopUs\Admin\Fields\Note` is not the dashboard's `WebtopUs\Admin\Widgets\Note`.

## Conditional fields

A field can show only while other fields have certain values. The form tests it in the browser as people type, and the server tests it again on save. A hidden field is neither validated nor written, and keeps its stored value unless `clearWhenHidden()`.

```php
Boolean::make('On Sale'),
Number::make('Discount')->showWhen('on_sale', true)->rules(['required']),
Url::make('Video URL')->showWhen('type', 'video')->clearWhenHidden(),
Text::make('Coupon')->hideWhen('status', Status::Draft),
Image::make('Cover')->showWhenFilled('title'),
Textarea::make('Reason')->showWhen(Condition::any(
    Condition::greaterThan('discount', 50),
    Condition::equals('type', ['press', 'legal']),
)),
```

- `Condition` methods: `equals()` (an array means any of them), `notEquals()`, `in()`, `notIn()`, `filled()`, `blank()`, `greaterThan()`, `lessThan()`, `all()`, `any()`, `not()`.
- Values are strings, numbers, booleans or backed enums. Never closures: conditions are data the browser evaluates.
- `required` on a conditional field only applies while it shows.
- Calling `showWhen()` twice requires both.
- A condition cannot read: a missing field, itself, `Password`, `Secret`, a field with no value of its own such as `HasMany` or `Computed`, or a field that is `inlineEditable()`. Cycles are refused. Each throws `LogicException` when the resource loads.
- No conditions inside `Repeater` items, or on tabs.
- Exports, the history and duplicates ignore conditions.

## Dependent fields

`dependsOn()` changes a field from other fields' values. The callback runs on the server each time those values change on the form, and again on save, so what validates is what the form offered.

```php
Select::make('Size')
    ->options(['s' => 'Small', 'm' => 'Medium', 'xl' => 'Extra large'])
    ->dependsOn('product_type', fn (Select $field, array $values) => $values['product_type'] === 'poster'
        ? $field->options(['s' => 'Small', 'm' => 'Medium'])->help('Posters come in two sizes.')
        : null),

BelongsTo::make('City')->resource(CityResource::class)
    ->dependsOn('country', fn (BelongsTo $field, array $values) => $field
        ->scopeOptions(fn (Builder $query) => $query->where('country_id', $values['country']))),
```

- `$values` is keyed by attribute and comes from the browser: treat it as untrusted.
- The callback may change options, help, rules, `readonly()` or anything else on the field. It cannot set another field's value.
- Lists, detail pages and exports do not run callbacks, so declare every option in `options()` and narrow it in the callback.
- `scopeOptions()` on `BelongsTo` and `BelongsToMany` also works without `dependsOn()`. `MorphTo` options cannot be scoped.
- The same sources are refused as for conditions, and a field with `dependsOn()` cannot be inline editable or a `Repeater` sub-field.

## Translatable fields

```php
Text::make('Title')->translatable()->rules(['required', 'max:255'])->sortable()->searchable(),
RichText::make('Body')->translatable(),
```

- The languages come from `content_locales` in `config/admin.php`, separate from `locales`, the admin's interface languages. The first is the main one.
- The column must be JSON, with an `array` or `json` cast, or the model uses `spatie/laravel-translatable`.
- `required` applies to the main language only. Other rules apply to every language. Errors are keyed `title.en`.
- `Rule::unique` does not work on translatable fields, and a `Slug` cannot be both `unique()` and translatable.
- In `title()`, read the value with `ContentLocales::translate($record, 'title')`, because the attribute holds a map:

```php
use WebtopUs\Admin\Support\ContentLocales;

public function title(Model $record): string
{
    return (string) ContentLocales::translate($record, 'title');
}
```

`admin:resource` makes JSON columns translatable for you. Which field types cannot be translatable is listed in [fields.md](fields.md#other-notes).
