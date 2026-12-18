<?php

use App\Admin\Fields\Mood;
use Illuminate\Support\Facades\File;
use WebtopUs\Admin\Fields\Field;

use function Pest\Laravel\artisan;

afterEach(function () {
    File::deleteDirectory(app_path('Admin/Fields'));
    File::deleteDirectory(resource_path('admin'));
});

it('creates the field class and its component', function () {
    artisan('admin:field', ['name' => 'StarRating'])
        ->expectsOutputToContain('app/Admin/Fields/StarRating.php')
        ->expectsOutputToContain('resources/admin/fields/StarRatingField.vue')
        ->expectsOutputToContain("StarRating::make('Label')")
        ->assertSuccessful();

    expect(File::get(app_path('Admin/Fields/StarRating.php')))
        ->toContain('namespace App\Admin\Fields;')
        ->toContain('class StarRating extends Field')
        ->toContain("return 'star-rating';")
        ->and(File::get(resource_path('admin/fields/StarRatingField.vue')))
        ->toContain('registers it as star-rating')
        ->toContain('{{ modelValue }}')
        ->toContain("{{ t('empty') }}")
        ->not->toContain('{{ class }}');
});

it('creates a class that works as a field', function () {
    artisan('admin:field', ['name' => 'Mood'])->assertSuccessful();

    require_once app_path('Admin/Fields/Mood.php');

    $field = Mood::make('Mood');

    expect($field)->toBeInstanceOf(Field::class)
        ->and($field->component())->toBe('mood')
        ->and($field->meta())->toBe([]);
});

it('accepts the name in other forms', function (string $name) {
    artisan('admin:field', ['name' => $name])->assertSuccessful();

    expect(app_path('Admin/Fields/StarRating.php'))->toBeFile()
        ->and(resource_path('admin/fields/StarRatingField.vue'))->toBeFile();
})->with(['StarRatingField', 'star-rating', 'star_rating']);

it('uses the configured resources folder and namespace', function () {
    config()->set('admin.resources.path', app_path('Backoffice'));
    config()->set('admin.resources.namespace', 'App\\Backoffice');

    artisan('admin:field', ['name' => 'StarRating'])->assertSuccessful();

    expect(File::get(app_path('Backoffice/Fields/StarRating.php')))->toContain('namespace App\Backoffice\Fields;');

    File::deleteDirectory(app_path('Backoffice'));
});

it('refuses a name that is not a class name', function (string $name) {
    artisan('admin:field', ['name' => $name])
        ->expectsOutputToContain('Use a plain class name')
        ->assertFailed();

    expect(resource_path('admin'))->not->toBeDirectory();
})->with(['9Lives', 'Field', 'Star Rating!']);

it('refuses the name of a built-in field and points to publishing it', function (string $name, string $component) {
    artisan('admin:field', ['name' => $name])
        ->expectsOutputToContain("php artisan admin:publish fields/{$component}")
        ->assertFailed();

    expect(app_path('Admin/Fields'))->not->toBeDirectory()
        ->and(resource_path('admin'))->not->toBeDirectory();
})->with([['Text', 'text'], ['BelongsToMany', 'belongs-to-many'], ['RichText', 'rich-text']]);

it('creates nothing when either file exists, unless forced', function () {
    File::ensureDirectoryExists(resource_path('admin/fields'));
    File::put(resource_path('admin/fields/StarRatingField.vue'), 'my component');

    artisan('admin:field', ['name' => 'StarRating'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(app_path('Admin/Fields/StarRating.php'))->not->toBeFile()
        ->and(File::get(resource_path('admin/fields/StarRatingField.vue')))->toBe('my component');

    artisan('admin:field', ['name' => 'StarRating', '--force' => true])->assertSuccessful();

    expect(app_path('Admin/Fields/StarRating.php'))->toBeFile()
        ->and(File::get(resource_path('admin/fields/StarRatingField.vue')))->toContain('registers it as star-rating');
});

it('creates the shared build files once and keeps existing ones', function () {
    artisan('admin:field', ['name' => 'StarRating'])->assertSuccessful();

    expect(File::get(resource_path('admin/index.js')))->toContain("import.meta.glob('./fields/*Field.vue'")
        ->and(resource_path('admin/vite.config.js'))->toBeFile();

    File::put(resource_path('admin/vite.config.js'), '// my build');

    artisan('admin:field', ['name' => 'Mood'])->assertSuccessful();

    expect(File::get(resource_path('admin/vite.config.js')))->toBe('// my build');
});

it('adds the component to an entry file that lists each one, and explains how to switch', function () {
    File::ensureDirectoryExists(resource_path('admin'));
    File::put(resource_path('admin/index.js'), "import TextField from './fields/TextField.vue';\nwindow.Admin.field('text', TextField);\n");

    artisan('admin:field', ['name' => 'StarRating'])
        ->expectsOutputToContain('lists each component')
        ->assertSuccessful();

    expect(File::get(resource_path('admin/index.js')))
        ->toContain("import StarRatingField from './fields/StarRatingField.vue';\nwindow.Admin.field('star-rating', StarRatingField);");
});
