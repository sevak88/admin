<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\File;
use WebtopUs\Admin\Fields\MorphTo;
use WebtopUs\Admin\Fields\Note;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\Fields\Section;
use WebtopUs\Admin\Fields\Tab;
use WebtopUs\Admin\Fields\Tags;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\FormActionPostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([FormActionPostResource::class]);
    FormActionPostResource::$received = [];
    FormActionPostResource::$actions = null;
    FormActionPostResource::$bulkActions = null;
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    FormActionPostResource::$received = [];
    FormActionPostResource::$actions = null;
    FormActionPostResource::$bulkActions = null;
});

function submitAction(Post $post, string $action, ?array $data = null): TestResponse
{
    return postJson(route('admin.api.records.actions.run', ['form-action-posts', $post, $action]), $data === null ? [] : ['data' => $data]);
}

function submitBulk(string $action, array $ids, array $data): TestResponse
{
    return postJson(route('admin.api.bulk-actions.run', ['form-action-posts', $action]), ['ids' => $ids, 'data' => $data]);
}

it('says which actions ask for values', function () {
    Post::factory()->create();

    $actions = collect(getJson(route('admin.api.records.index', 'form-action-posts'))->json('data.0.actions'))->pluck('form', 'key');
    $bulk = collect(getJson(route('admin.api.resources.show', 'form-action-posts'))->json('data.bulk_actions'))->pluck('form', 'key');

    expect($actions->all())->toBe(['refund' => true, 'plain' => false])
        ->and($bulk->all())->toBe(['raise' => true, 'delete' => false]);
});

it('describes the form and the values it starts with', function () {
    $post = Post::factory()->create(['views' => 7]);

    $form = getJson(route('admin.api.records.actions.form', ['form-action-posts', $post, 'refund']))->assertOk()->json('data');

    expect(array_column($form['fields'], 'attribute'))->toBe(['amount', 'reason', 'note', 'notify', 'on'])
        ->and(array_column($form['layout'], 'type'))->toBe(['note', 'columns', 'field', 'section'])
        ->and($form['values'])->toBe(['amount' => '7.00', 'reason' => 'other', 'note' => null, 'notify' => false, 'on' => '2026-03-14']);
});

it('passes the record and the cleaned values to the handler', function () {
    $post = Post::factory()->create();

    submitAction($post, 'refund', ['amount' => 12.5, 'reason' => 'other', 'note' => 'Wet box', 'notify' => '1', 'on' => '2026-05-06'])
        ->assertOk()
        ->assertJsonPath('data.message', 'Refunded 12.50');

    expect(FormActionPostResource::$received)->toBe([
        [$post->getKey(), ['amount' => '12.50', 'reason' => 'other', 'note' => 'Wet box', 'notify' => true, 'on' => '2026-05-06']],
    ]);
});

it('gives every declared value, and drops undeclared ones', function () {
    $post = Post::factory()->create();

    submitAction($post, 'refund', ['amount' => '1', 'reason' => 'damaged', 'title' => 'hacked', 'views' => 99])->assertOk();

    expect(FormActionPostResource::$received[0][1])->toBe(['amount' => '1.00', 'reason' => 'damaged', 'note' => null, 'notify' => false, 'on' => null])
        ->and($post->refresh()->getAttribute('title'))->not->toBe('hacked');
});

it('refuses bad values with errors by field, and runs nothing', function (mixed $data, array $errors) {
    $post = Post::factory()->create();

    submitAction($post, 'refund', $data)->assertUnprocessable()->assertJsonValidationErrors($errors);

    expect(FormActionPostResource::$received)->toBe([])
        ->and(AdminAuditLog::query()->count())->toBe(0);
})->with([
    'nothing sent' => [null, ['amount', 'reason']],
    'empty' => [['amount' => '', 'reason' => ''], ['amount', 'reason']],
    'not a price' => [['amount' => 'lots', 'reason' => 'damaged'], ['amount']],
    'unknown option' => [['amount' => '1', 'reason' => 'bored'], ['reason']],
    'shown and required' => [['amount' => '1', 'reason' => 'other'], ['note']],
    'list for text' => [['amount' => ['1'], 'reason' => 'damaged'], ['amount']],
]);

it('refuses data that is not a map', function () {
    postJson(route('admin.api.records.actions.run', ['form-action-posts', Post::factory()->create(), 'refund']), ['data' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
});

it('neither validates nor passes a value its condition hides', function () {
    submitAction(Post::factory()->create(), 'refund', ['amount' => '1', 'reason' => 'damaged', 'note' => str_repeat('x', 500)])->assertOk();

    expect(FormActionPostResource::$received[0][1]['note'])->toBeNull();
});

it('gives rule closures the record', function () {
    FormActionPostResource::$actions = [
        Action::make('Cut')->fields([Text::make('Amount')->rules(fn (?Post $post): array => ['numeric', 'max:'.($post?->getAttribute('views') ?? 0)])])->handle(fn () => null),
    ];
    $post = Post::factory()->create(['views' => 5]);

    submitAction($post, 'cut', ['amount' => '5'])->assertOk();
    submitAction($post, 'cut', ['amount' => '6'])->assertUnprocessable()->assertJsonValidationErrors('amount');
});

it('sanitizes rich text and cleans lists through their fields', function () {
    FormActionPostResource::$actions = [
        Action::make('Send')->fields([RichText::make('Message'), Tags::make('To')])->handle(function (Post $post, array $data): void {
            FormActionPostResource::$received[] = $data;
        }),
    ];

    submitAction(Post::factory()->create(), 'send', ['message' => '<p onclick="x()">Hi</p><script>x</script>', 'to' => [' a ', 'A', 'b']])->assertOk();

    expect(FormActionPostResource::$received[0]['message'])->toContain('<p>Hi</p>')->not->toContain('onclick')->not->toContain('script')
        ->and(FormActionPostResource::$received[0]['to'])->toBe(['a', 'b']);
});

it('repeats every check of running for the form', function (string $user, string $action, int $status) {
    $post = Post::factory()->create(['title' => 'Locked']);
    actingAs(User::query()->firstWhere('name', $user) ?? User::named($user), 'admin');

    getJson(route('admin.api.records.actions.form', ['form-action-posts', $post, $action]))->assertStatus($status);
    submitAction($post, $action, ['amount' => '1', 'reason' => 'damaged'])->assertStatus($status);

    expect(FormActionPostResource::$received)->toBe([]);
})->with([
    'hidden for this record' => ['editor', 'refund', 403],
    'refused ability' => ['viewer', 'refund', 403],
    'unknown' => ['editor', 'missing', 404],
    'outsider' => ['outsider', 'refund', 403],
]);

it('refuses guests', function () {
    $post = Post::factory()->create();
    auth('admin')->logout();

    getJson(route('admin.api.records.actions.form', ['form-action-posts', $post, 'refund']))->assertUnauthorized();
});

it('has no form for an action without fields, and runs it as before', function () {
    $post = Post::factory()->create();

    getJson(route('admin.api.records.actions.form', ['form-action-posts', $post, 'plain']))->assertNotFound();
    postJson(route('admin.api.bulk-actions.form', ['form-action-posts', 'delete']), ['ids' => [$post->getKey()]])->assertNotFound();
    submitAction($post, 'plain', ['amount' => 'ignored'])->assertOk();

    expect(FormActionPostResource::$received)->toBe([['plain', 1]]);
});

it('passes only the values to a standalone action', function () {
    getJson(route('admin.api.actions.form', ['form-action-posts', 'import']))->assertOk()->assertJsonPath('data.values.from', '2026-01-01');
    postJson(route('admin.api.actions.run', ['form-action-posts', 'import']), ['data' => ['from' => 'soon']])->assertUnprocessable()->assertJsonValidationErrors('from');
    postJson(route('admin.api.actions.run', ['form-action-posts', 'import']), ['data' => ['from' => '2026-02-03']])->assertOk();

    expect(FormActionPostResource::$received)->toBe([[['from' => '2026-02-03']]]);
});

it('passes the records and the values to a bulk action, and fills from the selection', function () {
    $posts = Post::factory()->count(2)->create(['views' => 3]);
    $ids = $posts->modelKeys();

    postJson(route('admin.api.bulk-actions.form', ['form-action-posts', 'raise']), ['ids' => $ids])
        ->assertOk()->assertJsonPath('data.values.by', 6);

    submitBulk('raise', $ids, ['by' => 0])->assertUnprocessable()->assertJsonValidationErrors('by');
    expect(FormActionPostResource::$received)->toBe([]);

    submitBulk('raise', $ids, ['by' => 4])->assertOk();
    expect(FormActionPostResource::$received)->toBe([[$ids, ['by' => 4]]]);
});

it('repeats the checks of a bulk action for its form', function () {
    $post = Post::factory()->create();

    postJson(route('admin.api.bulk-actions.form', ['form-action-posts', 'raise']), ['ids' => [$post->getKey(), 999]])->assertUnprocessable();
    postJson(route('admin.api.bulk-actions.form', ['form-action-posts', 'raise']), [])->assertUnprocessable();

    actingAs(User::named('viewer'), 'admin');
    postJson(route('admin.api.bulk-actions.form', ['form-action-posts', 'raise']), ['ids' => [$post->getKey()]])->assertForbidden();
});

it('keeps the values in the history only when auditData() asks for it', function () {
    $post = Post::factory()->create();

    submitAction($post, 'refund', ['amount' => '1', 'reason' => 'other', 'note' => 'Wet', 'notify' => true])->assertOk();

    expect(AdminAuditLog::query()->sole()->meta['input'])->toBe([
        ['label' => 'Amount', 'value' => '1.00'],
        ['label' => 'Reason', 'value' => 'Other'],
        ['label' => 'Note', 'value' => 'Wet'],
        ['label' => 'Notify', 'value' => 'Yes'],
    ]);

    AdminAuditLog::query()->delete();
    $posts = Post::factory()->count(2)->create();
    submitBulk('raise', $posts->modelKeys(), ['by' => 4])->assertOk();

    expect(AdminAuditLog::query()->count())->toBe(2)
        ->and(AdminAuditLog::query()->get()->every(fn (AdminAuditLog $log): bool => $log->meta === ['bulk' => true]))->toBeTrue();
});

it('gives a subclass its values through input()', function () {
    $action = new class('Custom') extends Action
    {
        public function run(?Model $record): mixed
        {
            FormActionPostResource::$received[] = $this->input();

            return null;
        }
    };
    FormActionPostResource::$actions = [$action->fields([Text::make('Reason')])];

    submitAction(Post::factory()->create(), 'custom', ['reason' => 'x'])->assertOk();

    expect(FormActionPostResource::$received)->toBe([['reason' => 'x']]);
});

it('refuses fields an action cannot ask for', function (array $items) {
    Action::make('Ask')->fields($items);
})->with([
    'nothing' => [fn () => []],
    'a tab' => [fn () => [Tab::make('More', [Text::make('Title')])]],
    'a polymorphic relationship' => [fn () => [MorphTo::make('Commentable')->types([CategoryResource::class])]],
    'pivot fields' => [fn () => [BelongsToMany::make('Categories')->resource(CategoryResource::class)->pivotFields([Number::make('Quantity')])]],
    'an upload' => [fn () => [File::make('Invoice')]],
    'a password' => [fn () => [Password::make('Password')]],
    'translatable' => [fn () => [Text::make('Title')->translatable()]],
    'read-only' => [fn () => [Text::make('Title')->readonly()]],
    'dependent' => [fn () => [Text::make('Title'), Text::make('Slug')->dependsOn('title', fn () => null)]],
    'repeated' => [fn () => [Text::make('Title'), Section::make('More', [Text::make('Title')])]],
    'a condition on a missing field' => [fn () => [Text::make('Title')->showWhen('missing', 1)]],
    'a note on a missing field' => [fn () => [Text::make('Title'), Note::make('Hi')->showWhen('missing', 1)]],
])->throws(LogicException::class);

it('refuses fields on actions that run no code of their own', function (Closure $configure) {
    $configure();
})->with([
    'a link' => [fn () => Action::link('Open', fn (): string => '/x')->fields([Text::make('Title')])],
    'the built-in delete' => [fn () => BulkAction::delete()->fields([Text::make('Title')])],
])->throws(LogicException::class, 'runs no code of its own');

it('refuses to fill a field that is not there', function () {
    Action::make('Ask')->fields([Text::make('Title')])->fillUsing(fn (): array => ['other' => 1])->formDefinition(null);
})->throws(LogicException::class, 'fills [other]');
