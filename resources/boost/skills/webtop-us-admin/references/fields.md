# Fields

Full guides: [How fields work](https://admin.webtop.us/docs/fields/), [Text](https://admin.webtop.us/docs/fields/text.html), [Numbers and prices](https://admin.webtop.us/docs/fields/numbers.html), [Choices](https://admin.webtop.us/docs/fields/choices.html), [Dates and times](https://admin.webtop.us/docs/fields/dates.html), [Files and images](https://admin.webtop.us/docs/fields/files.html), [File library and media](https://admin.webtop.us/docs/fields/file-library.html), [Rich text, Markdown and code](https://admin.webtop.us/docs/fields/rich-text.html), [Repeater](https://admin.webtop.us/docs/fields/repeater.html), [Addresses and maps](https://admin.webtop.us/docs/fields/maps.html).

Every field is created with `Type::make('Label', 'attribute')`. The attribute defaults to the label in snake case. All field classes are in `WebtopUs\Admin\Fields`.

## Methods every field has

| Method | Effect |
| --- | --- |
| `rules(array or Closure)` | Rules for create and update. A closure gets the record, or `null` when creating |
| `creationRules(...)`, `updateRules(...)` | Extra rules for one form only |
| `sortable()`, `searchable()` | List sorting and `LIKE` search. Needs a real column |
| `readonly()` | Shows the value and ignores submitted values |
| `default(value)` | Starting value on the create form |
| `help('text')` | Help text under the input |
| `hideFromIndex()`, `hideFromDetail()` | Hide on the list or the detail page |
| `hideWhenCreating()`, `hideWhenUpdating()` | Hide on one form, and stop it being written there |
| `inlineEditable()` | Edit from the list cell, see [actions.md](actions.md#inline-editing) |
| `translatable()` | One value per content language, see [forms.md](forms.md#translatable-fields) |
| `showWhen()`, `hideWhen()`, `showWhenFilled()`, `clearWhenHidden()` | Conditional fields, see [forms.md](forms.md#conditional-fields) |
| `dependsOn(attributes, callback)` | Change the field from other fields' values, see [forms.md](forms.md#dependent-fields) |

- Each type validates its own values, so a `Number` refuses text and an `Email` refuses a bad address with no host rule. Add `required`, `max:` and the like yourself.
- A field without `required` is nullable.
- For a unique column: `->rules(fn (?Model $record): array => ['required', Rule::unique('posts', 'slug')->ignore($record)])`.
- `Password` and `Secret` take `required` in `creationRules()`, because an empty input on edit keeps the stored value.

## Field types

| Class | Stores | Options |
| --- | --- | --- |
| `Text` | String | `prefix()`, `suffix()` |
| `Textarea` | String. Hidden from the list | `rows(int)` |
| `RichText` | Sanitized HTML. Hidden from the list | `editor('tiptap' or 'quill' or 'suneditor')`, `allowImages()`, `allowAttributes([...])`, `fullHtml()` |
| `Markdown` | Markdown text. Hidden from the list | `toolbar([...])`, `allowImages()`, `rows(int)` |
| `Code` | Text, or a JSON value with `json()`. Hidden from the list | `json()`, `rows(int)`, `tabSize(int)` |
| `Email` | String, validated as an email | None |
| `Url` | `http` or `https` URL | None |
| `Phone` | String as typed, validated as a phone number | None |
| `Slug` | `my-post-2` | `from('title')`, `unique()` |
| `Password` | `Hash::make()` hash, never sent back. Hidden from list and detail | `withGenerator(int $length = 20)` |
| `Secret` | Plain value code reads back, such as an API token, never sent to the browser | `clearable()`. Use an `encrypted` cast to encrypt it |
| `Hidden` | Any value, sent with no input. Not a secret: the browser sees it | None |
| `Number` | Number | `min()`, `max()`, `step()`, `prefix()`, `suffix()` |
| `Price` | Decimal string such as `"1299.50"`, or integer cents with `minorUnits()` | `currency('EUR')`, `decimals(int)`, `minorUnits()`, `min()`, `max()` |
| `Slider` | Number, 0 to 100 by default | As `Number` |
| `Rating` | Whole number from 1 | `max(int)`, 2 to 10, default 5 |
| `Boolean` | Boolean | None |
| `Select` | One option key, or a JSON list with `multiple()` | `options([...] or Closure)`, `enum(Enum::class)`, `multiple()`, `radio()`, `checkboxes()`, `buttons()`, `inline()`, `descriptions([...])`, `badges([...])` |
| `Country` | ISO 3166-1 code, such as `AM` | `only([...])`, `except([...])`, `first([...])`, `add([...])`, and `Select` displays |
| `Locale` | ISO 639-1 language code | As `Country` |
| `Timezone` | Identifier such as `Asia/Yerevan` | As `Country`, plus `withOffsets()` |
| `Year` | Whole number | As `Country`, plus `min(int)`, `max(int)` |
| `Color` | Hex such as `#2450c9` | None |
| `Icon` | A Lucide icon name | `only()`, `except()`, `first()` |
| `Tags` | JSON list of texts | `suggestions([...] or Closure)`, `maxTags(int)`, `tagRules([...])` |
| `KeyValue` | JSON object | `keyLabel()`, `valueLabel()`, `maxRows(int)` |
| `Date` | `Y-m-d` | None |
| `DateTime` | `Y-m-d H:i:s`, no timezone conversion | None |
| `Time` | `H:i:s` | `withSeconds()`, `minuteStep(int)`, `min('09:00')`, `max('18:00')` |
| `Month` | `Y-m` text, or the first day with a date cast | `min('2026-03')`, `max('2026-11')` |
| `DateRange` | Two columns, value `{start, end}` | `endsAt('ends_on')`, required, `withTime()`, `openEnded()`, `min()`, `max()` |
| `Address` | The address text, plus optional point and part columns. Value `{address, lat, lng, parts}` | `autocomplete(bool)`, `coordinates('lat', 'lng')` or `coordinates('json_column')`, `parts([...])`, `countries([...])`, `provider()`, `center()`, `zoom()` |
| `Location` | A point on a map in two decimal columns, or one JSON column. Value `{lat, lng}` | `longitude('lng')` or `json()`, required, `search()`, `countries([...])`, `provider()`, `center()`, `zoom()` |
| `File` | Path on a disk | `disk()`, `directory()`, `visibility()`, `keepFiles()` |
| `Image` | Path on a disk, images only, no SVG | As `File` |
| `Gallery` | JSON list of paths, or `{path, alt}` with `altText()` | As `File`, plus `files()`, `altText()`, `minFiles(int)`, `maxFiles(int)` |
| `FileManager` | Path of a file chosen from a shared library | `disk()`, `root()`, `images()`, `visibility()` |
| `Media` | Nothing in the table: one file in a spatie medialibrary collection | `collection()`, `images()`, `fromUrl()`, `preview('thumb')`, `disk()` |
| `Repeater` | JSON list of objects | `fields([...])`, required, `itemLabel('attribute')`, `minItems(int)`, `maxItems(int)`, `collapsed()` |
| `Computed` | Nothing: a value from a closure on the list and detail page | `using(Closure)`, required, `with('relation')`, `prefix()`, `suffix()` |

Relationship fields are in [relationships.md](relationships.md).

## Choices

```php
Select::make('Status')->options(['draft' => 'Draft', 'published' => 'Published'])->rules(['required']),
Select::make('Priority')->enum(Priority::class)->buttons()->badges(['high' => 'red', 'low' => 'gray']),
Select::make('Plan')->options(['free' => 'Free', 'pro' => 'Pro'])->radio()->inline()->descriptions(['pro' => 'Adds exports.']),
Select::make('Topics')->options([...])->checkboxes(),        // several, as checkboxes
Select::make('Labels')->options([...])->multiple()->rules(['max:3']), // needs a JSON column
Country::make('Country')->only(['AM', 'GE', 'DE'])->first(['AM']),
```

- `enum()` takes a backed enum. Labels come from the enum's `label()` method when it has one, or the case name in words.
- Badge colours: `gray`, `blue`, `green`, `red`, `amber`, `purple`.
- `radio()` cannot be combined with `multiple()`.
- Options must list every stored value, because lists and the detail page label values from `options()`.
- For records of another table, use `BelongsTo` or `BelongsToMany`, not `Select`.

## Files

```php
File::make('Contract')->disk('local')->directory('contracts')->rules(['required', 'mimes:pdf', 'max:10240']),
Image::make('Cover')->disk('public')->directory('covers')->visibility('public')->rules(['max:2048']),
Gallery::make('Photos')->disk('public')->altText()->maxFiles(6)->rules(['max:2048']),
FileManager::make('Hero Image')->disk('public')->root('media')->images(),
Media::make('Featured Image')->collection('featured')->images()->fromUrl()->preview('thumb'),
```

- The disk defaults to `filesystems.default`, the directory to the attribute name. The column holds the path.
- Rules such as `mimes:` and `max:` apply to each uploaded file. Dangerous extensions such as `php`, `html` and `svg` are always refused.
- Replaced and deleted files are removed, unless `keepFiles()` or the record is only soft deleted. `FileManager` never deletes library files.
- The admin shows files through signed links behind its own login, so private disks work.
- `Media` needs `spatie/laravel-medialibrary` and a model implementing `HasMedia`.
- File fields cannot be inline edited or used in a `Repeater`. Duplicates leave out `File`, `Image`, `Gallery` and `Media`, and copy `FileManager`.

## Rich text, Markdown and code

```php
RichText::make('Content')->rules(['nullable', 'max:65535']),
RichText::make('Body')->editor('suneditor')->fullHtml(),     // keeps styles and classes
Markdown::make('Notes')->allowImages(),
Code::make('Settings')->json(),                               // validated JSON, cast column recommended
```

- Every editor's HTML is sanitized on save and on read. Scripts, event handlers and frames are always removed. `fullHtml()` keeps static HTML with styles and classes, and only SunEditor keeps that markup while editing.
- Set a `max` rule: the sanitizer has no length limit.
- The default editor comes from `admin.rich_text.editor` or `ADMIN_RICH_TEXT_EDITOR`.

## Addresses and maps

```php
Address::make('Address')                                       // text with suggestions as you type
    ->coordinates('latitude', 'longitude')                     // also store the point, and show a map
    ->parts(['city' => 'city', 'postcode' => 'zip', 'country_code' => 'country'])
    ->countries(['de', 'at']),
Address::make('Billing address')->autocomplete(false),         // a plain input
Location::make('Location', 'latitude')->longitude('longitude')->search(),
Location::make('Drop-off point')->json(),                      // {"lat": .., "lng": ..} in one column
```

- Use `decimal(10, 7)` columns for coordinates, or a JSON column with an `array` cast for `json()`.
- `parts()` names columns for parts of the chosen place: `house_number`, `street`, `city`, `state`, `postcode`, `country` and `country_code`. Parts are written only when a suggestion is chosen, and no other field may write those columns. Show a part elsewhere with a `readonly()` field.
- The host's rules on `Address` apply to the text. `required` never needs the point, because an address may be typed that no provider knows. A `required` `Location` needs both coordinates.
- Providers come from `admin.maps`: `osm`, the default, draws OpenStreetMap tiles with Leaflet and searches with Photon, with no key. `google` needs `ADMIN_GOOGLE_MAPS_KEY`. Pick one per field with `provider('google')`, or for all with `ADMIN_MAP_PROVIDER`. Never show Google's suggestions on an `osm` map: Google's terms forbid it.
- Neither field can be translatable, inline edited, in a `Repeater` or in an action form.

## Repeater

```php
Repeater::make('FAQ', 'faq')
    ->fields([
        Text::make('Question')->rules(['required', 'max:255']),
        RichText::make('Answer'),
    ])
    ->itemLabel('question')->minItems(1)->maxItems(10),
```

- The column must be JSON, or text holding JSON. An `array` cast is recommended.
- Sub-fields cannot be relationships, `MorphTo` included, uploads, `FileManager`, `DateRange`, `Address`, `Location`, `Slug`, `Password`, `Secret`, `KeyValue`, `Computed` or another `Repeater`, and cannot have conditions, `dependsOn()`, `translatable()` or `readonly()`. The whole repeater can be `translatable()`.

## Other notes

- `Tags` suggests but never enforces. Use `Select::multiple()` for fixed choices.
- `KeyValue` cannot be translatable, inline edited or repeated.
- `Computed` is never on a form and never written, sorted or searched. Eager load what its closure reads with `with()`, or in `query()`.
- `DateRange` writes two columns, so no other field may write the second one. The same goes for the point and part columns of `Address` and `Location`.
- `DateTime` and `Time` do no timezone conversion.
- Only `Text`, `Textarea`, `RichText`, `Code` without `json()`, `Slug`, `Url`, `Number`, `Color` and `Repeater` can be translatable. `translatable()` throws for every other type, including `Select` and the lists built on it (`Country`, `Locale`, `Timezone`, `Year`, `Icon`), `Address`, `Location`, `Markdown`, `Email`, `Phone`, `Price`, `Slider`, `Rating`, `Boolean`, dates, uploads, relationships, `Tags`, `KeyValue`, `Password`, `Secret`, `Hidden` and `Computed`.

## A field type of your own

`php artisan admin:field StarRating` writes `app/Admin/Fields/StarRating.php` and `resources/admin/fields/StarRatingField.vue`. See [customising.md](customising.md#custom-field-types).
