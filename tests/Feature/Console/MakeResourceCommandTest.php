<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Tests\Fixtures\Article;
use WebtopUs\Admin\Tests\Fixtures\Contact;
use WebtopUs\Admin\Tests\Fixtures\HiddenPost;
use WebtopUs\Admin\Tests\Fixtures\HostAdmin\AdminUser as HostAdminUser;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\artisan;

beforeEach(function () {
    $this->resourceDirectory = sys_get_temp_dir().'/admin-resources-'.uniqid();
    config()->set('admin.resources.path', $this->resourceDirectory);
    config()->set('admin.resources.namespace', 'GeneratedAdmin'.uniqid());
});

afterEach(function () {
    File::deleteDirectory($this->resourceDirectory);
    File::delete(File::glob(app_path('Policies/*Policy.php')));
});

function generatedResource(string $directory, string $class): object
{
    require_once "{$directory}/{$class}.php";

    $fullClass = config('admin.resources.namespace').'\\'.$class;

    return new $fullClass;
}

function generateFor(string $model, array $options = []): PendingCommand
{
    return artisan('admin:resource', ['name' => class_basename($model), '--model' => $model, ...$options]);
}

it('creates a resource that loads and uses the right field types', function () {
    generateFor(Product::class)->assertSuccessful();

    $resource = generatedResource($this->resourceDirectory, 'ProductResource');
    $types = collect($resource->fields())->mapWithKeys(fn ($field) => [$field->attribute => class_basename($field)]);

    expect($types->all())->toBe([
        'name' => 'Text',
        'description' => 'Textarea',
        'price' => 'Number',
        'in_stock' => 'Boolean',
        'status' => 'Text',
        'released_on' => 'Date',
        'available_at' => 'DateTime',
    ])->and($resource::model())->toBe(Product::class);
});

it('uses Email and Url fields for columns named like them', function () {
    generateFor(Contact::class)->assertSuccessful();

    $resource = generatedResource($this->resourceDirectory, 'ContactResource');
    $types = collect($resource->fields())->mapWithKeys(fn ($field) => [$field->attribute => class_basename($field)]);

    expect($types['email'])->toBe('Email')
        ->and($types['website'])->toBe('Url')
        ->and(File::get($this->resourceDirectory.'/ContactResource.php'))
        ->toContain("Email::make('Email')->rules(['nullable', 'string', 'max:255'])->sortable()->searchable()");
});

it('uses a unique Slug field following the title for a slug column', function () {
    generateFor(Post::class)->assertSuccessful();

    expect(File::get($this->resourceDirectory.'/PostResource.php'))
        ->toContain("Slug::make('Slug')->from('title')->unique()->rules(['required', 'string', 'max:255'])->sortable()->searchable()")
        ->not->toContain("Rule::unique('posts', 'slug')");
});

it('uses the name column as the record title', function () {
    generateFor(Product::class)->assertSuccessful();

    $resource = generatedResource($this->resourceDirectory, 'ProductResource');

    expect($resource->title(new Product(['name' => 'Lamp'])))->toBe('Lamp');
});

it('requires columns that cannot be empty', function () {
    generateFor(Product::class)->assertSuccessful();

    $fields = collect(generatedResource($this->resourceDirectory, 'ProductResource')->fields())->keyBy('attribute');

    expect($fields['name']->rulesFor(FieldContext::Create))->toContain('required')
        ->and($fields['description']->rulesFor(FieldContext::Create))->not->toContain('required');
});

it('adds a unique rule that ignores the current record', function () {
    generateFor(User::class)->assertSuccessful();

    expect(File::get("{$this->resourceDirectory}/UserResource.php"))
        ->toContain("Rule::unique('users', 'email')->ignore(\$record)");
});

it('never generates sensitive or internal columns', function () {
    Schema::table('posts', function ($table) {
        $table->string('password')->nullable();
        $table->string('reset_token')->nullable();
        $table->string('api_key')->nullable();
    });

    generateFor(Post::class)->assertSuccessful();

    expect(File::get("{$this->resourceDirectory}/PostResource.php"))
        ->not->toContain("'password'")
        ->not->toContain('Password')
        ->not->toContain('draft_token')
        ->not->toContain('Api Key')
        ->not->toContain("make('Id'")
        ->not->toContain('created_at');
});

it('skips hidden model attributes', function () {
    generateFor(HiddenPost::class)->assertSuccessful();

    expect(File::get("{$this->resourceDirectory}/HiddenPostResource.php"))->not->toContain('internal_notes');
});

it('makes JSON and array-cast columns translatable', function () {
    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);

    generateFor(Article::class)
        ->expectsOutputToContain('Made [title] translatable')
        ->assertSuccessful();

    $resource = generatedResource($this->resourceDirectory, 'ArticleResource');
    $fields = collect($resource->fields())->keyBy('attribute');

    expect($fields['title'])->toBeInstanceOf(Text::class)
        ->and($fields['title']->isTranslatable())->toBeTrue()
        ->and($fields['summary'])->toBeInstanceOf(Textarea::class)
        ->and($fields['summary']->isTranslatable())->toBeTrue();

    $article = new Article;
    $article->setAttribute('title', ['en' => 'Hello', 'hy' => 'Բարեւ']);

    app()->setLocale('hy');

    expect($resource->title($article))->toBe('Բարեւ');
});

it('points out foreign keys it skipped', function () {
    generateFor(Product::class)
        ->expectsOutputToContain("BelongsTo::make('Category')")
        ->assertSuccessful();
});

it('creates a policy that accepts admin users', function () {
    generateFor(Product::class)->assertSuccessful();

    expect(File::get(app_path('Policies/ProductPolicy.php')))
        ->toContain('use WebtopUs\Admin\Tests\Fixtures\Product;')
        ->toContain('public function update(AdminUser $user, Product $product): bool');
});

it('imports AdminUser once in a policy for the AdminUser model', function () {
    generateFor(AdminUser::class)
        ->expectsOutputToContain('Gate::policy(AdminUser::class, AdminUserPolicy::class)')
        ->assertSuccessful();

    $policyPath = app_path('Policies/AdminUserPolicy.php');

    expect(substr_count(File::get($policyPath), 'use WebtopUs\Admin\Models\AdminUser;'))->toBe(1)
        ->and(File::get($policyPath))->toContain('public function update(AdminUser $user, AdminUser $adminUser): bool')
        ->and(exec('php -l '.escapeshellarg($policyPath).' 2>&1', result_code: $exitCode))->toContain('No syntax errors')
        ->and($exitCode)->toBe(0);
});

it('types a policy with the host model when it extends AdminUser', function () {
    generateFor(HostAdminUser::class)->assertSuccessful();

    $policyPath = app_path('Policies/AdminUserPolicy.php');
    $policy = File::get($policyPath);

    expect($policy)->toContain('use WebtopUs\Admin\Tests\Fixtures\HostAdmin\AdminUser;')
        ->not->toContain('use WebtopUs\Admin\Models\AdminUser;')
        ->toContain('public function update(AdminUser $user, AdminUser $adminUser): bool')
        ->and(exec('php -l '.escapeshellarg($policyPath).' 2>&1', result_code: $exitCode))->toContain('No syntax errors')
        ->and($exitCode)->toBe(0);
});

it('names the record parameter so a User model does not redefine the admin user', function () {
    generateFor(User::class)->assertSuccessful();

    $policy = File::get(app_path('Policies/UserPolicy.php'));

    expect($policy)->toContain('public function update(AdminUser $user, User $record): bool')
        ->and(exec('php -l '.escapeshellarg(app_path('Policies/UserPolicy.php')).' 2>&1', result_code: $exitCode))->toContain('No syntax errors')
        ->and($exitCode)->toBe(0);
});

it('warns that a generated policy allows every admin user', function () {
    generateFor(Product::class)->expectsOutputToContain('allows every admin user')->assertSuccessful();
});

it('keeps an existing policy', function () {
    File::ensureDirectoryExists(app_path('Policies'));
    File::put(app_path('Policies/ProductPolicy.php'), '<?php // customised');

    generateFor(Product::class)->expectsOutputToContain('must accept AdminUser')->assertSuccessful();

    expect(File::get(app_path('Policies/ProductPolicy.php')))->toContain('customised');
});

it('skips the policy on request', function () {
    generateFor(Product::class, ['--without-policy' => true])->assertSuccessful();

    expect(app_path('Policies/ProductPolicy.php'))->not->toBeFile();
});

it('refuses to overwrite an existing resource', function () {
    generateFor(Product::class)->assertSuccessful();

    File::put("{$this->resourceDirectory}/ProductResource.php", '<?php // customised');

    generateFor(Product::class)->assertFailed();

    expect(File::get("{$this->resourceDirectory}/ProductResource.php"))->toContain('customised');
});

it('overwrites a resource with the force option', function () {
    generateFor(Product::class)->assertSuccessful();

    File::put("{$this->resourceDirectory}/ProductResource.php", '<?php // customised');

    generateFor(Product::class, ['--force' => true])->assertSuccessful();

    expect(File::get("{$this->resourceDirectory}/ProductResource.php"))->not->toContain('customised');
});

it('accepts a name ending in Resource', function () {
    artisan('admin:resource', ['name' => 'ProductResource', '--model' => Product::class])->assertSuccessful();

    expect("{$this->resourceDirectory}/ProductResource.php")->toBeFile();
});

it('fails for a missing model', function () {
    artisan('admin:resource', ['name' => 'Missing'])
        ->expectsOutputToContain('does not exist')
        ->assertFailed();
});

it('rejects a name that could escape the directory', function () {
    artisan('admin:resource', ['name' => '../../Evil', '--model' => Product::class])->assertFailed();

    expect(File::glob(sys_get_temp_dir().'/Evil*'))->toBe([]);
});
