<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Code;
use WebtopUs\Admin\Fields\Icon;
use WebtopUs\Admin\Fields\Markdown;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Support\FrontendConfig;
use WebtopUs\Admin\Support\IconNames;
use WebtopUs\Admin\Support\MarkdownRenderer;
use WebtopUs\Admin\Tests\Fixtures\Campaign;
use WebtopUs\Admin\Tests\Fixtures\CampaignResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Widgets\Actions;
use WebtopUs\Admin\Widgets\Note;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Campaign::class, OpenPolicy::class);
    Admin::resources([CampaignResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function storeCampaign(array $attributes): TestResponse
{
    return postJson(route('admin.api.records.store', 'campaigns'), ['name' => 'Spring', ...$attributes]);
}

it('stores code as typed, with its spacing', function () {
    $code = "<ul>\n    <li>\tOne</li>\n</ul>";

    storeCampaign(['snippet' => $code])->assertCreated()->assertJsonPath('data.fields.snippet', $code);

    expect(DB::table('campaigns')->value('snippet'))->toBe($code);
});

it('stores JSON through a cast, and as text without one', function () {
    storeCampaign(['settings' => '{"b": [], "a": {}, "n": 1.5, "ü": "x/y"}', 'raw' => '{"b":   1}'])->assertCreated()
        ->assertJsonPath('data.fields.raw', '{"b":   1}')
        ->assertJsonPath('data.fields.settings', "{\n    \"b\": [],\n    \"a\": {},\n    \"n\": 1.5,\n    \"ü\": \"x/y\"\n}");

    $row = DB::table('campaigns')->sole();

    expect($row->raw)->toBe('{"b":   1}')
        ->and(json_decode($row->settings))->toEqual((object) ['b' => [], 'a' => (object) [], 'n' => 1.5, 'ü' => 'x/y'])
        ->and(Campaign::query()->sole()->getAttribute('settings'))->toBe(['b' => [], 'a' => [], 'n' => 1.5, 'ü' => 'x/y']);
});

it('keeps an empty object an object through a save with no change', function () {
    $campaign = Campaign::query()->create(['name' => 'Spring']);
    DB::table('campaigns')->update(['settings' => '{"empty":{},"list":[]}']);

    $shown = getJson(route('admin.api.records.edit', ['campaigns', $campaign]))->json('data.fields.settings');
    putJson(route('admin.api.records.update', ['campaigns', $campaign]), ['name' => 'Spring', 'settings' => $shown])->assertOk();

    expect(DB::table('campaigns')->value('settings'))->toBe('{"empty":{},"list":[]}');
});

it('refuses text that is not JSON', function (mixed $value, string $attribute) {
    storeCampaign([$attribute => $value])->assertUnprocessable()->assertJsonValidationErrors($attribute);
})->with([
    'broken' => ['{"a": 1', 'settings'],
    'trailing comma' => ['[1,]', 'raw'],
    'a list' => [['a' => 1], 'settings'],
    'code as a list' => [['a'], 'snippet'],
]);

it('clears code, and shows nothing for an empty column', function () {
    $campaign = Campaign::query()->create(['name' => 'Spring', 'settings' => ['a' => 1], 'snippet' => 'x']);

    putJson(route('admin.api.records.update', ['campaigns', $campaign]), ['name' => 'Spring', 'settings' => null, 'snippet' => ''])->assertOk()
        ->assertJsonPath('data.fields.settings', null)->assertJsonPath('data.fields.snippet', null);

    expect(DB::table('campaigns')->sole())->settings->toBeNull()->snippet->toBeNull();
});

it('reads JSON from a cast whose stored text is not JSON', function () {
    $campaign = (new Campaign)->mergeCasts(['settings' => 'encrypted:array']);
    $campaign->setAttribute('settings', ['a' => 1]);

    expect(Code::make('Settings')->json()->resolve($campaign))->toBe("{\n    \"a\": 1\n}");
});

it('keeps JSON as text inside a repeater', function () {
    $repeater = Repeater::make('Raw')->fields([Code::make('Config')->json()]);
    $campaign = new Campaign;

    $repeater->fill($campaign, [['config' => '{"a":{}}']]);

    expect($repeater->resolve($campaign))->toBe([['config' => '{"a":{}}']]);
});

it('shows Markdown formatted and stores it as typed', function () {
    $markdown = "## Hello\n\n- **one**\n- ~~two~~\n\n| a | b |\n| - | -: |\n| 1 | 2 |";

    $response = storeCampaign(['body' => $markdown])->assertCreated()->assertJsonPath('data.fields.body', $markdown);

    expect($response->json('data.labels.body'))
        ->toContain('<h2>Hello</h2>', '<strong>one</strong>', '<del>two</del>', '<table>', '<td align="right">2</td>')
        ->and(DB::table('campaigns')->value('body'))->toBe($markdown);
});

it('never lets Markdown run code or load what it should not', function (string $markdown, array $absent) {
    $html = (string) MarkdownRenderer::render($markdown, allowsImages: true);

    foreach ($absent as $text) {
        expect($html)->not->toContain($text);
    }
})->with([
    'script' => ['<script>alert(1)</script>', ['<script']],
    'inline html' => ['<img src=x onerror=alert(1)>', ['<img']],
    'html in a list' => ["- <a href='javascript:x' onclick=x>y</a>", ['<a']],
    'javascript link' => ['[x](javascript:alert(1))', ['javascript:']],
    'mixed case link' => ['[x](JaVaScRiPt:alert(1))', ['avaScRiPt:']],
    'data link' => ['[x](data:text/html;base64,PHNjcmlwdD4=)', ['data:text']],
    'vbscript autolink' => ['<vbscript:msgbox(1)>', ['href="vbscript']],
    'data image' => ['![x](data:image/svg+xml;base64,PHN2Zz4=)', ['<img', 'data:image']],
    'attribute breakout' => ['[x](https://example.test/"onmouseover="alert(1))', ['" onmouseover', '"onmouseover="']],
    'title breakout' => ['[x](https://example.test "a\" onclick=\"b")', ['onclick="b']],
    'iframe' => ['<iframe src="https://example.test"></iframe>', ['<iframe']],
]);

it('shows images only where they are allowed', function () {
    expect(MarkdownRenderer::render('![A *cat*](https://example.test/cat.png)', allowsImages: true))->toContain('<img src="https://example.test/cat.png" alt="A cat"')
        ->and(MarkdownRenderer::render('![A cat](https://example.test/cat.png)'))->toBe('<p>A cat</p>')
        ->and(MarkdownRenderer::render("  \n"))->toBeNull()
        ->and(MarkdownRenderer::render(null))->toBeNull();
});

it('renders a preview for admins only', function () {
    postJson(route('admin.api.markdown.preview'), ['markdown' => '**Hi** <script>x</script>'])->assertOk()
        ->assertJsonPath('data.html', '<p><strong>Hi</strong> &lt;script&gt;x&lt;/script&gt;</p>');
    postJson(route('admin.api.markdown.preview'), ['markdown' => ''])->assertOk()->assertJsonPath('data.html', null);
    postJson(route('admin.api.markdown.preview'), ['markdown' => str_repeat('a', Markdown::MAX_LENGTH + 1)])->assertUnprocessable();
    postJson(route('admin.api.markdown.preview'), ['markdown' => ['x']])->assertUnprocessable();

    actingAs(User::named('outsider'), 'admin');
    postJson(route('admin.api.markdown.preview'), ['markdown' => 'x'])->assertForbidden();

    auth('admin')->logout();
    postJson(route('admin.api.markdown.preview'), ['markdown' => 'x'])->assertUnauthorized();
});

it('offers only toolbar buttons that fit the field', function () {
    expect(Markdown::make('Body')->meta()['toolbar'])->not->toContain('image')
        ->and(Markdown::make('Body')->allowImages()->meta()['toolbar'])->toBe(Markdown::TOOLBAR)
        ->and(Markdown::make('Body')->toolbar(['link', 'bold', 'link'])->meta()['toolbar'])->toBe(['link', 'bold'])
        ->and(Markdown::make('Body')->toolbar([])->meta()['toolbar'])->toBe([]);
});

it('exports Markdown and code as typed, and an icon by name', function () {
    $campaign = new Campaign(['body' => '**Hi**', 'snippet' => 'a < b', 'icon' => 'truck']);

    expect(Markdown::make('Body')->exportValue($campaign))->toBe('**Hi**')
        ->and(Code::make('Snippet')->exportValue($campaign))->toBe('a < b')
        ->and(Icon::make('Icon')->exportValue($campaign))->toBe('truck');
});

it('lists the icons of the built file, and only those', function () {
    preg_match_all('/(?:[{,])"?([a-z0-9-]+)"?:\[\[[`"][a-z]+[`"],\{/', (string) file_get_contents(__DIR__.'/../../../dist/admin-icons.js'), $drawn);

    expect(IconNames::all())->toHaveKey('truck', 'Truck')->toHaveKey('shopping-cart', 'Shopping Cart')
        ->and(count(IconNames::all()))->toBeGreaterThan(1500)
        ->and(array_diff(array_map(fn (string $name): string => $name, $drawn[1]), array_keys(IconNames::all())))->toBe([]);
});

it('has every bundled icon name in the full set', function () {
    preg_match('/const icons: Record<string, Component> = \{(.*?)\n\};/s', (string) file_get_contents(__DIR__.'/../../../resources/js/lib/icons.ts'), $block);
    preg_match_all("/^\\s+'?([a-z0-9-]+)'?:/m", $block[1], $bundled);

    expect($bundled[1])->toContain('trash', 'eye')
        ->and(array_diff($bundled[1], array_keys(IconNames::all())))->toBe([]);
});

it('takes any icon name on actions and widgets', function () {
    expect(Action::make('Hide')->icon('eye-off')->toDefinition()['icon'])->toBe('eye-off')
        ->and(BulkAction::make('Hide')->icon('eye-off')->toDefinition()['icon'])->toBe('eye-off')
        ->and(Note::make('Hello')->content('<p>Hi</p>')->icon('coffee')->definition()['icon'])->toBe('coffee');
});

it('refuses an icon name that is not a Lucide icon', function (Closure $configure) {
    $configure();
})->with([
    'action' => [fn () => Action::make('Hide')->icon('eye-of')],
    'bulk action' => [fn () => BulkAction::make('Hide')->icon('Eye')],
    'widget' => [fn () => Note::make('Hello')->icon('<svg>')],
    'widget link' => [fn () => Actions::make('Shortcuts')->link('Reports', '/reports', 'chart')],
])->throws(InvalidArgumentException::class, 'is not a Lucide icon name');

it('saves a known icon and refuses any other', function () {
    storeCampaign(['icon' => 'truck'])->assertCreated()->assertJsonPath('data.fields.icon', 'truck');

    foreach (['not-an-icon', 'skull', 'Truck', '<svg>'] as $icon) {
        storeCampaign(['icon' => $icon])->assertUnprocessable()->assertJsonValidationErrors('icon');
    }
});

it('keeps a stored icon that is no longer offered', function () {
    $campaign = Campaign::query()->create(['name' => 'Spring', 'icon' => 'renamed-away']);

    putJson(route('admin.api.records.update', ['campaigns', $campaign]), ['name' => 'Summer', 'icon' => 'renamed-away'])->assertOk();
    putJson(route('admin.api.records.update', ['campaigns', $campaign]), ['name' => 'Summer', 'icon' => 'other-missing'])->assertUnprocessable();
});

it('sends icon names only when the list is narrowed', function () {
    expect(Icon::make('Icon')->meta())->toBe(['names' => null])
        ->and(Icon::make('Icon')->only(['truck', 'box'])->meta()['names'])->toBe(['box', 'truck'])
        ->and(Icon::make('Icon')->only(['truck', 'box'])->first(['truck'])->meta()['names'])->toBe(['truck', 'box'])
        ->and(Icon::make('Icon')->except(['skull'])->meta()['names'])->not->toContain('skull')->toContain('truck');
});

it('sends the address of the icons file once it is published', function () {
    expect(FrontendConfig::make())->toHaveKey('iconsUrl');
});

it('refuses what these fields cannot do', function (Closure $configure) {
    $configure();
})->with([
    'several icons' => [fn () => Icon::make('Icon')->multiple()],
    'an icon of the host' => [fn () => Icon::make('Icon')->add(['logo' => 'Logo'])],
    'JSON per language' => [fn () => Code::make('Settings')->json()->translatable()],
    'JSON after languages' => [fn () => Code::make('Settings')->translatable()->json()],
    'Markdown per language' => [fn () => Markdown::make('Body')->translatable()],
    'a wide tab' => [fn () => Code::make('Snippet')->tabSize(9)],
    'an unknown button' => [fn () => Markdown::make('Body')->toolbar(['table'])],
    'code in a cell' => [fn () => Code::make('Snippet')->inlineEditable()],
    'Markdown in a cell' => [fn () => Markdown::make('Body')->inlineEditable()],
])->throws(LogicException::class);

it('can be asked for by an action', function () {
    expect(Action::make('Send')->fields([Markdown::make('Message'), Icon::make('Icon'), Code::make('Data')->json()])->form())->not->toBeNull();
});
