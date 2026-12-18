<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Columns;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\Heading;
use WebtopUs\Admin\Fields\Note;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\Section;
use WebtopUs\Admin\Fields\Tab;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Tests\Fixtures\LaidOutPostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostPolicy;
use WebtopUs\Admin\Tests\Fixtures\TabbedPostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Post::class, PostPolicy::class);
    Admin::resources([LaidOutPostResource::class, TabbedPostResource::class]);
    actingAs(User::named('editor'), 'admin');
});

/**
 * @param  array<int, mixed>  $items
 */
function resourceWithItems(array $items): Resource
{
    return new class($items) extends Resource
    {
        /**
         * @param  array<int, mixed>  $items
         */
        public function __construct(private array $items = []) {}

        public static function model(): string
        {
            return Post::class;
        }

        public function fields(): array
        {
            return $this->items;
        }
    };
}

it('lists fields inside columns and sections in place, with their tab', function () {
    $fields = (new LaidOutPostResource)->flatFields();

    expect(array_map(fn (Field $field): array => [$field->attribute, $field->tabKey()], $fields))->toBe([
        ['title', null], ['slug', null], ['body', 'content'], ['views', 'content'], ['draft_token', 'content'],
    ]);
});

it('describes the layout as a tree that names fields', function () {
    $layout = getJson(route('admin.api.resources.show', 'laid-out-posts'))->assertOk()->json('data.layout');

    expect($layout[0])->toBe([
        'type' => 'columns', 'columns' => 2, 'show_when' => null,
        'items' => [['type' => 'field', 'attribute' => 'title'], ['type' => 'field', 'attribute' => 'slug']],
        'tab' => null,
    ])->and($layout[1])->toMatchArray(['type' => 'note', 'text' => "Two\nlines", 'tone' => 'warning', 'tab' => null])
        ->and($layout[1]['show_when'])->toBe(['attribute' => 'title', 'operator' => 'equals', 'value' => 'Draft'])
        ->and($layout[2])->toMatchArray(['type' => 'section', 'key' => 'text', 'label' => 'Text', 'description' => 'What readers see.', 'collapsible' => true, 'collapsed' => true, 'tab' => 'content'])
        ->and(array_column($layout[2]['items'], 'type'))->toBe(['heading', 'field', 'columns'])
        ->and($layout[2]['items'][0])->toBe(['type' => 'heading', 'label' => 'Writing', 'description' => 'Keep it short.', 'show_when' => null])
        ->and($layout[2]['items'][2]['columns'])->toBe(3);
});

it('describes a resource without layout elements as its fields in order', function () {
    expect(getJson(route('admin.api.resources.show', 'tabbed-posts'))->json('data.layout'))->toBe([
        ['type' => 'field', 'attribute' => 'title', 'tab' => null],
        ['type' => 'field', 'attribute' => 'slug', 'tab' => null],
        ['type' => 'field', 'attribute' => 'body', 'tab' => 'content'],
        ['type' => 'field', 'attribute' => 'views', 'tab' => 'seo'],
        ['type' => 'field', 'attribute' => 'draft_token', 'tab' => 'seo'],
    ]);
});

it('gives two sections with one title their own keys', function () {
    $layout = resourceWithItems([
        Section::make('Address', [Text::make('Title')]),
        Section::make('Address', [Text::make('Slug')]),
        Section::make('Հասցե', [Text::make('Body')]),
        Section::make('!!!', [Text::make('Views')]),
    ])->layout();

    expect(array_unique(array_column($layout, 'key')))->toHaveCount(4)
        ->and(array_column($layout, 'key'))->toContain('address', 'address-2', 'section');
});

it('validates and writes fields inside sections and columns', function () {
    postJson(route('admin.api.records.store', 'laid-out-posts'), ['title' => 'Long', 'slug' => 'b'])
        ->assertUnprocessable()->assertJsonValidationErrors('body');

    postJson(route('admin.api.records.store', 'laid-out-posts'), ['title' => 'Long', 'slug' => 'b', 'body' => 'Text', 'views' => '5', 'draft_token' => 'x'])->assertCreated();

    expect(DB::table('posts')->sole())->body->toBe('Text')->draft_token->toBe('x');
});

it('neither validates nor writes the fields of a section its condition hides', function () {
    $post = Post::factory()->create(['title' => 'Long', 'slug' => 'b', 'body' => 'Kept', 'draft_token' => 'kept']);

    putJson(route('admin.api.records.update', ['laid-out-posts', $post]), ['title' => 'Short', 'slug' => 'b', 'body' => '', 'draft_token' => 'changed'])->assertOk();

    expect($post->refresh())->title->toBe('Short')->body->toBe('Kept')->draft_token->toBe('kept');
});

it('combines the conditions of a section and the columns inside', function (string $title, string $slug, array $hidden) {
    $post = Post::factory()->create(['title' => $title, 'slug' => $slug, 'body' => 'Text']);

    expect(getJson(route('admin.api.records.show', ['laid-out-posts', $post]))->json('data.hidden'))->toBe($hidden);
})->with([
    'both pass' => ['Long', 'b', []],
    'columns fail' => ['Longer', 'c', ['views', 'draft_token']],
    'section fails' => ['Short', 'b', ['body', 'views', 'draft_token']],
]);

it('combines a field\'s own condition with its section\'s', function () {
    $resource = resourceWithItems([
        Text::make('Title'), Text::make('Slug'),
        Section::make('More', [Text::make('Body')->showWhenFilled('slug')])->showWhen('title', 'Long'),
    ]);

    expect($resource->hiddenAttributesFor(Post::factory()->make(['title' => 'Long', 'slug' => 'x'])))->toBe([])
        ->and($resource->hiddenAttributesFor(Post::factory()->make(['title' => 'Long', 'slug' => ''])))->toBe(['body'])
        ->and($resource->hiddenAttributesFor(Post::factory()->make(['title' => 'Short', 'slug' => 'x'])))->toBe(['body']);
});

it('reads the same fields again without adding a section\'s condition twice', function () {
    $resource = resourceWithItems([Text::make('Title'), Section::make('More', [Text::make('Body')])->showWhen('title', 'Long')]);

    $first = $resource->field('body')?->visibilityCondition()?->toDefinition();

    expect($resource->field('body')?->visibilityCondition()?->toDefinition())->toBe($first)
        ->and($first)->toBe(['attribute' => 'title', 'operator' => 'equals', 'value' => 'Long']);
});

it('refuses conditions the form could not test', function (array $items, string $message) {
    expect(fn () => resourceWithItems($items)->flatFields())->toThrow(LogicException::class, $message);
})->with([
    'a section on a missing field' => [fn () => [Section::make('More', [Text::make('Body')])->showWhen('missing', 1)], 'no other field in fields() has that attribute'],
    'a section on a field inside it' => [fn () => [Section::make('More', [Text::make('Title'), Text::make('Body')])->showWhen('title', 'x')], '[title]'],
    'a note on a missing field' => [fn () => [Text::make('Title'), Note::make('Hi')->showWhen('missing', 1)], 'shows a note depending on [missing]'],
    'a heading on a password' => [fn () => [Password::make('Password'), Heading::make('Hi')->showWhenFilled('password')], 'no value a condition can read'],
    'a note inside a section on a missing field' => [fn () => [Section::make('More', [Text::make('Body'), Note::make('Hi')->showWhen('missing', 1)])], 'depending on [missing]'],
    'columns on an inline editable field' => [fn () => [Text::make('Title')->inlineEditable(), Columns::make([Text::make('Body'), Text::make('Slug')])->showWhen('title', 'x')], 'cannot be edited inline'],
]);

it('refuses what an element cannot hold, and settings it cannot draw', function (Closure $configure) {
    $configure();
})->with([
    'empty section' => [fn () => Section::make('More', [])],
    'empty columns' => [fn () => Columns::make([])],
    'section in a section' => [fn () => Section::make('More', [Section::make('Inner', [Text::make('Title')])])],
    'tab in a section' => [fn () => Section::make('More', [Tab::make('Inner', [Text::make('Title')])])],
    'columns in columns' => [fn () => Columns::make([Columns::make([Text::make('Title')])])],
    'note in columns' => [fn () => Columns::make([Note::make('Hi')])],
    'text in a section' => [fn () => Section::make('More', ['title'])],
    'one column' => [fn () => Columns::make([Text::make('Title')])->columns(1)],
    'five columns' => [fn () => Columns::make([Text::make('Title')])->columns(5)],
    'unknown tone' => [fn () => Note::make('Hi')->tone('pink')],
    'showWhen without a value' => [fn () => Section::make('More', [Text::make('Title')])->showWhen('title')],
])->throws(InvalidArgumentException::class);

it('refuses a field listed both inside and outside a section', function () {
    resourceWithItems([Text::make('Title'), Section::make('More', [Text::make('Title')])])->flatFields();
})->throws(LogicException::class, '[title] field more than once');

it('counts columns from the items, up to four', function (int $items, int $columns) {
    expect(Columns::make(array_map(fn (int $number): Text => Text::make("Field {$number}"), range(1, $items)))->toDefinition()['columns'])->toBe($columns);
})->with([[1, 2], [2, 2], [3, 3], [4, 4], [6, 4]]);

it('opens a section that stops being collapsible', function () {
    expect(Section::make('More', [Text::make('Title')])->collapsed()->collapsible(false)->toDefinition())->toMatchArray(['collapsible' => false, 'collapsed' => false])
        ->and(Section::make('More', [Text::make('Title')])->collapsible()->toDefinition())->toMatchArray(['collapsible' => true, 'collapsed' => false]);
});

it('searches and sorts fields inside sections and columns', function () {
    Post::factory()->create(['title' => 'B', 'body' => 'apples']);
    Post::factory()->create(['title' => 'A', 'body' => 'pears']);

    getJson(route('admin.api.records.index', ['laid-out-posts', 'search' => 'apples']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'B');
    getJson(route('admin.api.records.index', ['laid-out-posts', 'sort' => 'title', 'direction' => 'asc']))->assertJsonPath('data.0.title', 'A');
});

it('lists every field of a tab, including those in sections', function () {
    $tab = Tab::make('Content', [Text::make('Title'), Section::make('More', [Columns::make([Text::make('Body'), Text::make('Slug')])])]);

    expect(array_map(fn (Field $field): string => $field->attribute, $tab->fields()))->toBe(['title', 'body', 'slug']);
});
