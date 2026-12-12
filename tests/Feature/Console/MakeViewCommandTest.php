<?php

use Illuminate\Support\Facades\File;

use function Pest\Laravel\artisan;

afterEach(function () {
    File::deleteDirectory(resource_path('admin'));
    File::deleteDirectory(resource_path('views/admin-screens'));
});

it('creates a Vue view and the shared build that registers it', function () {
    artisan('admin:view', ['path' => 'orders/Show.vue'])
        ->expectsOutputToContain('resources/admin/views/orders/Show.vue')
        ->expectsOutputToContain("'show' => 'orders/Show.vue'")
        ->assertSuccessful();

    expect(File::get(resource_path('admin/views/orders/Show.vue')))->toContain('<slot />')
        ->and(File::get(resource_path('admin/index.js')))->toContain("import.meta.glob('./views/**/*.vue'")
        ->and(resource_path('admin/vite.config.js'))->toBeFile();
});

it('creates a Blade view without the build', function () {
    artisan('admin:view', ['path' => 'admin-screens.orders.show'])
        ->expectsOutputToContain('resources/views/admin-screens/orders/show.blade.php')
        ->assertSuccessful();

    expect(resource_path('views/admin-screens/orders/show.blade.php'))->toBeFile()
        ->and(resource_path('admin'))->not->toBeDirectory();
});

it('makes an older entry file register views, once, and keeps its lines', function () {
    File::ensureDirectoryExists(resource_path('admin'));
    File::put(resource_path('admin/index.js'), "window.Admin.slot('topbar.end', Mine);\n");

    artisan('admin:view', ['path' => 'orders/Show.vue'])->assertSuccessful();
    artisan('admin:view', ['path' => 'orders/Edit.vue'])
        ->expectsOutputToContain("'edit' => 'orders/Edit.vue'")
        ->assertSuccessful();

    $entry = File::get(resource_path('admin/index.js'));

    expect($entry)->toStartWith("window.Admin.slot('topbar.end', Mine);\n")
        ->and(substr_count($entry, './views/**/*.vue'))->toBe(1);

    // A listed entry file still gets each new field by name, although views are now found by file name.
    artisan('admin:field', ['name' => 'StarRating'])->assertSuccessful();

    expect(File::get(resource_path('admin/index.js')))->toContain("window.Admin.field('star-rating', StarRatingField);");

    File::deleteDirectory(app_path('Admin/Fields'));
});

it('keeps an existing view unless forced', function () {
    File::ensureDirectoryExists(resource_path('admin/views'));
    File::put(resource_path('admin/views/Welcome.vue'), 'mine');

    artisan('admin:view', ['path' => 'Welcome.vue'])->expectsOutputToContain('already exists')->assertFailed();

    expect(File::get(resource_path('admin/views/Welcome.vue')))->toBe('mine');

    artisan('admin:view', ['path' => 'Welcome.vue', '--force' => true])->assertSuccessful();

    expect(File::get(resource_path('admin/views/Welcome.vue')))->toContain('<slot />');
});

it('refuses a path outside the views folders', function (string $path) {
    artisan('admin:view', ['path' => $path])->expectsOutputToContain('Use a path such as')->assertFailed();

    expect(resource_path('admin'))->not->toBeDirectory();
})->with(['../Show.vue', '/etc/Show.vue', 'orders//Show.vue', 'shop::orders.show', '']);
