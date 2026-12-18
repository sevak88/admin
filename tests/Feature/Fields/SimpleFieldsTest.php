<?php

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Computed;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Hidden;
use WebtopUs\Admin\Fields\KeyValue;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Phone;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Tags;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\Device;
use WebtopUs\Admin\Tests\Fixtures\DeviceResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Device::class, OpenPolicy::class);
    Admin::resources([DeviceResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function storeDevice(array $attributes): TestResponse
{
    return postJson(route('admin.api.records.store', 'devices'), ['name' => 'Scale', ...$attributes]);
}

it('sends prefixes and suffixes to the frontend and leaves the value alone', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'devices'))->json('data.fields'))->keyBy('attribute');

    expect($fields['name']['meta'])->toBe(['prefix' => '#'])
        ->and($fields['weight']['meta'])->toBe(['min' => null, 'max' => null, 'step' => null, 'suffix' => ' kg']);

    storeDevice(['weight' => 2.5])->assertCreated()->assertJsonPath('data.fields.name', 'Scale');

    $device = Device::query()->sole();

    expect(Text::make('Name')->prefix('#')->exportValue($device))->toBe('Scale')
        ->and(Number::make('Weight')->suffix(' kg')->exportValue($device))->toBe(2.5);
});

it('accepts phone numbers as people write them', function (string $number) {
    storeDevice(['support_phone' => $number])->assertCreated()->assertJsonPath('data.fields.support_phone', $number);
})->with(['112', '+374 10 123456', '(020) 7946-0018', '555.0100 x12', '+1 555/0100 ext. 7']);

it('refuses text that is not a phone number', function (mixed $number) {
    storeDevice(['support_phone' => $number])->assertUnprocessable()->assertJsonValidationErrors('support_phone');
})->with(['word' => 'call me', 'too short' => '12', 'too long' => '1234567890123456', 'markup' => '<b>5550100</b>', 'plus inside' => '555+0100', 'only marks' => '() -', 'list' => [['5550100']]]);

it('writes a hidden field, checks its rules and leaves it off lists and pages', function () {
    $id = storeDevice(['source' => 'import'])->assertCreated()->assertJsonMissingPath('data.fields.source')->json('data.id');

    expect(Device::query()->find($id)->getAttribute('source'))->toBe('import');

    storeDevice(['source' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('source');

    $field = collect(getJson(route('admin.api.resources.show', 'devices'))->json('data.fields'))->firstWhere('attribute', 'source');

    expect($field['meta']['hidden_input'])->toBeTrue()
        ->and($field['default'])->toBe('admin')
        ->and($field['visibility'])->toBe(['index' => false, 'detail' => false, 'create' => true, 'update' => true]);
});

it('stores tags trimmed and once each, with and without a cast', function () {
    storeDevice(['labels' => ['Sale', ' new ', 'sale'], 'notes' => ['Ամառ', 'a/b']])
        ->assertCreated()
        ->assertJsonPath('data.fields.labels', ['Sale', 'new'])
        ->assertJsonPath('data.fields.notes', ['Ամառ', 'a/b']);

    $row = DB::table('devices')->sole();

    expect(json_decode($row->labels, true))->toBe(['Sale', 'new'])
        ->and($row->notes)->toBe('["Ամառ","a/b"]');
});

it('reads empty and unexpected stored tags as a clean list', function (?string $stored, array $expected) {
    $device = Device::query()->create(['name' => 'Scale', 'notes' => $stored]);

    getJson(route('admin.api.records.show', ['devices', $device]))->assertJsonPath('data.fields.notes', $expected);
})->with([
    'null' => [null, []],
    'not json' => ['plain', []],
    'mixed' => ['["a", 5, null, {"x": 1}, "", "a"]', ['a', '5']],
]);

it('stores an empty list when every tag is removed', function () {
    $device = Device::query()->create(['name' => 'Scale', 'labels' => ['new'], 'notes' => '["x"]']);

    putJson(route('admin.api.records.update', ['devices', $device]), ['name' => 'Scale', 'labels' => [], 'notes' => null])->assertOk();

    expect(DB::table('devices')->sole())->labels->toBe('[]')->notes->toBe('[]');
});

it('refuses tags that break the limits or the rules of a tag', function (mixed $labels, string $errorKey) {
    storeDevice(['labels' => $labels])->assertUnprocessable()->assertJsonValidationErrors($errorKey);
})->with([
    'not a list' => ['new', 'labels'],
    'a map' => [['a' => 'new'], 'labels'],
    'too many' => [['a', 'b', 'c', 'd'], 'labels'],
    'tag rule' => [['ok', 'not ok'], 'labels.1'],
    'nested' => [[['x']], 'labels.0'],
    'too long' => [[str_repeat('a', 256)], 'labels.0'],
]);

it('requires a tag when the host says so', function () {
    expect(Validator::make(['tags' => []], Tags::make('Tags')->rules(['required'])->validationRules(FieldContext::Create))->fails())->toBeTrue();
});

it('reads tag suggestions from a closure', function () {
    expect(Tags::make('Tags')->suggestions(fn (): array => ['x' => 'a', 'y' => 'a', 'z' => 'b'])->meta()['suggestions'])->toBe(['a', 'b']);
});

it('stores rows as an object in order, with and without a cast', function () {
    $rows = [['key' => 'b', 'value' => '1'], ['key' => 'a', 'value' => null], ['key' => '7', 'value' => 'ք']];

    storeDevice(['settings' => $rows, 'headers' => $rows])
        ->assertCreated()
        ->assertJsonPath('data.fields.settings', [['key' => 'b', 'value' => '1'], ['key' => 'a', 'value' => ''], ['key' => '7', 'value' => 'ք']]);

    $row = DB::table('devices')->sole();

    expect(json_decode($row->settings, true))->toBe(['b' => '1', 'a' => '', 7 => 'ք'])
        ->and($row->headers)->toBe('{"b":"1","a":"","7":"ք"}');
});

it('keeps the stored type of values whose text did not change', function () {
    $device = Device::query()->create(['name' => 'Scale', 'settings' => ['count' => 5, 'on' => true, 'none' => null, 'nested' => ['x' => 1], 'text' => 'a']]);

    $rows = getJson(route('admin.api.records.show', ['devices', $device]))->json('data.fields.settings');

    expect($rows)->toBe([
        ['key' => 'count', 'value' => '5'], ['key' => 'on', 'value' => 'true'], ['key' => 'none', 'value' => ''],
        ['key' => 'nested', 'value' => '{"x":1}'], ['key' => 'text', 'value' => 'a'],
    ]);

    KeyValue::make('Settings')->fill($device, [...array_slice($rows, 0, 4), ['key' => 'text', 'value' => 'b']]);

    expect($device->getAttribute('settings'))->toBe(['count' => 5, 'on' => true, 'none' => null, 'nested' => ['x' => 1], 'text' => 'b']);

    KeyValue::make('Settings')->fill($device, [['key' => 'count', 'value' => '6']]);

    expect($device->getAttribute('settings'))->toBe(['count' => '6']);
});

it('reads rows from every kind of stored value', function (string $cast, mixed $stored) {
    $device = (new Device)->mergeCasts(['settings' => $cast]);
    $device->setAttribute('settings', $stored);

    expect(KeyValue::make('Settings')->resolve($device))->toBe([['key' => 'a', 'value' => '1']]);
})->with(['object' => ['object', ['a' => '1']], 'collection' => ['collection', ['a' => '1']], 'array object' => [AsArrayObject::class, ['a' => '1']]]);

it('refuses rows that are not a key and a value, and names them by position', function (mixed $settings, string $errorKey) {
    storeDevice(['settings' => $settings])->assertUnprocessable()->assertJsonValidationErrors($errorKey);
})->with([
    'text' => ['x', 'settings'],
    'a map' => [['a' => 'b'], 'settings'],
    'missing key' => [[['key' => '', 'value' => 'x']], 'settings.0.key'],
    'repeated key' => [[['key' => 'a', 'value' => '1'], ['key' => 'a', 'value' => '2']], 'settings.1.key'],
    'extra part' => [[['key' => 'a', 'value' => '1', 'type' => 'x']], 'settings.0'],
    'nested value' => [[['key' => 'a', 'value' => ['x']]], 'settings.0.value'],
    'too many' => [array_map(fn (int $number): array => ['key' => "k{$number}", 'value' => ''], range(1, 4)), 'settings'],
]);

it('treats keys that look like the same number as different', function () {
    storeDevice(['settings' => [['key' => '1', 'value' => 'a'], ['key' => '01', 'value' => 'b']]])->assertCreated();
});

it('names row errors after the field, position and column', function () {
    $response = storeDevice(['settings' => [['key' => 'a', 'value' => ''], ['key' => null, 'value' => '']]]);

    expect($response->json('errors')['settings.1.key'][0])->toBe('The Settings #2 Option field is required.');
});

it('sends key value labels and starting rows to the frontend', function () {
    $field = collect(getJson(route('admin.api.resources.show', 'devices'))->json('data.fields'))->firstWhere('attribute', 'settings');

    expect($field['meta'])->toBe(['key_label' => 'Option', 'value_label' => 'Value', 'max_rows' => 3, 'owns_item_errors' => true])
        ->and($field['default'])->toBe([['key' => 'mode', 'value' => 'auto']]);
});

it('refuses limits below one and a default that is not an array', function (Closure $configure) {
    $configure();
})->with([
    'tags' => [fn () => Tags::make('Tags')->maxTags(0)],
    'rows' => [fn () => KeyValue::make('Settings')->maxRows(0)],
    'default' => [fn () => KeyValue::make('Settings')->default('x')],
])->throws(InvalidArgumentException::class);

it('shows a computed value on lists and pages, never on a form, and ignores submitted values', function () {
    $category = Category::query()->create(['name' => 'Kitchen']);
    $device = Device::query()->create(['name' => 'Scale', 'category_id' => $category->getKey()]);

    getJson(route('admin.api.records.show', ['devices', $device]))->assertJsonPath('data.fields.summary', 'Scale in Kitchen');
    getJson(route('admin.api.records.index', 'devices'))->assertJsonPath('data.0.fields.summary', 'Scale in Kitchen');

    putJson(route('admin.api.records.update', ['devices', $device]), ['name' => 'Oven', 'summary' => 'hacked'])
        ->assertOk()
        ->assertJsonPath('data.fields.summary', 'Oven in Kitchen');

    $field = collect(getJson(route('admin.api.resources.show', 'devices'))->json('data.fields'))->firstWhere('attribute', 'summary');

    expect($field['visibility'])->toBe(['index' => true, 'detail' => true, 'create' => false, 'update' => false])
        ->and($field['sortable'])->toBeFalse()
        ->and($field['searchable'])->toBeFalse();
});

it('eager loads the relationship a computed value reads', function () {
    $category = Category::query()->create(['name' => 'Kitchen']);

    foreach (range(1, 3) as $number) {
        Device::query()->create(['name' => "Scale {$number}", 'category_id' => $category->getKey()]);
    }

    DB::enableQueryLog();
    getJson(route('admin.api.records.index', 'devices'))->assertOk();

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from "categories"')))->toHaveCount(1);
});

it('turns computed values into text', function (mixed $value, mixed $expected) {
    expect(Computed::make('Value')->using(fn (): mixed => $value)->resolve(new Device))->toBe($expected);
})->with([
    'true' => [true, 'Yes'], 'false' => [false, 'No'], 'number' => [1.5, 1.5], 'null' => [null, null],
    'date' => [new DateTimeImmutable('2026-03-14 09:30:00'), '2026-03-14 09:30:00'], 'list' => [['a'], '["a"]'],
]);

it('refuses a computed field without a closure', function () {
    Computed::make('Value')->forResource(new DeviceResource);
})->throws(LogicException::class, 'Call using() on it');

it('exports tags, rows and computed values as text', function () {
    $device = new Device(['name' => 'Scale', 'labels' => ['a', 'b'], 'settings' => ['x' => 1, 'y' => true]]);

    expect(Tags::make('Labels')->exportValue($device))->toBe('a, b')
        ->and(Tags::make('Notes')->exportValue($device))->toBeNull()
        ->and(KeyValue::make('Settings')->exportValue($device))->toBe('x: 1, y: true')
        ->and(KeyValue::make('Headers')->exportValue($device))->toBeNull()
        ->and(Computed::make('Total')->using(fn (): int => 3)->exportValue($device))->toBe(3);
});

it('records tag and row changes in the audit log, and never a computed value', function () {
    $device = Device::query()->create(['name' => 'Scale', 'labels' => ['a'], 'settings' => ['x' => '1']]);

    putJson(route('admin.api.records.update', ['devices', $device]), ['name' => 'Oven', 'labels' => ['a', 'b'], 'settings' => [['key' => 'x', 'value' => '1']]])->assertOk();

    expect(array_keys((array) AdminAuditLog::query()->sole()->changes))->toBe(['name', 'labels']);
});

it('refuses translations, inline edits and repeaters where a field cannot support them', function (Closure $configure) {
    $configure();
})->with([
    'translatable phone' => [fn (): Field => Phone::make('Phone')->translatable()],
    'translatable hidden' => [fn (): Field => Hidden::make('Source')->translatable()],
    'translatable tags' => [fn (): Field => Tags::make('Tags')->translatable()],
    'translatable rows' => [fn (): Field => KeyValue::make('Settings')->translatable()],
    'translatable computed' => [fn (): Field => Computed::make('Total')->translatable()],
    'inline hidden' => [fn (): Field => Hidden::make('Source')->inlineEditable()],
    'inline rows' => [fn (): Field => KeyValue::make('Settings')->inlineEditable()],
    'inline computed' => [fn (): Field => Computed::make('Total')->inlineEditable()],
    'repeated rows' => [fn (): Field => Repeater::make('Items')->fields([KeyValue::make('Settings')])],
    'repeated computed' => [fn (): Field => Repeater::make('Items')->fields([Computed::make('Total')])],
])->throws(LogicException::class);

it('can repeat tags, phones and hidden values', function () {
    $repeater = Repeater::make('Notes')->fields([Tags::make('Labels'), Phone::make('Phone'), Hidden::make('Kind')]);
    $item = ['labels' => ['a', 'b'], 'phone' => '5550100', 'kind' => 'x'];
    $device = new Device(['name' => 'Scale']);

    $repeater->fill($device, [$item]);

    expect($repeater->resolve($device))->toBe([$item]);
});
