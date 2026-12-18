<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use WebtopUs\Admin\Console\PublishCommand;
use WebtopUs\Admin\Facades\Admin;

use function Pest\Laravel\artisan;

afterEach(function () {
    File::deleteDirectory(resource_path('views/vendor/admin'));
    File::deleteDirectory(resource_path('admin'));
    File::deleteDirectory(lang_path('vendor/admin'));
    File::delete(config_path('admin.php'));
});

/**
 * Make the view finder see files published during the test, as a fresh request would.
 */
function usePublishedViews(): void
{
    app('view')->getFinder()->flush();
    app('view')->prependNamespace('admin', resource_path('views/vendor/admin'));
}

it('lists what can be published', function () {
    artisan('admin:publish', ['--list' => true])
        ->expectsOutputToContain('views/login')
        ->expectsOutputToContain('views/layouts/guest')
        ->expectsOutputToContain('fields/text')
        ->expectsOutputToContain('fields/belongs-to')
        ->expectsOutputToContain('lang/ui')
        ->expectsOutputToContain('config')
        ->expectsOutputToContain('views/partials/guest/brand')
        ->expectsOutputToContain('views/components/auth/input')
        ->assertSuccessful();
});

it('describes each view with the comment it starts with', function () {
    artisan('admin:publish', ['--list' => true])
        ->expectsOutputToContain('The logo above the auth forms')
        ->doesntExpectOutputToContain('Replace it with an image')
        ->assertSuccessful();
});

it('lists without asking when not interactive', function () {
    artisan('admin:publish', ['--no-interaction' => true])
        ->expectsOutputToContain('views/login')
        ->assertSuccessful();
});

it('publishes what is picked from the search', function () {
    artisan('admin:publish')
        ->expectsQuestion('What would you like to publish?', 'brand')
        ->expectsChoice('What would you like to publish?', ['views/partials/guest/brand'], ['views/partials/guest/brand', 'views/partials/guest/brand: The logo above the auth forms'])
        ->assertSuccessful();

    expect(resource_path('views/vendor/admin/partials/guest/brand.blade.php'))->toBeFile()
        ->and(resource_path('views/vendor/admin/login.blade.php'))->not->toBeFile();
});

it('publishes several items at once', function () {
    artisan('admin:publish', ['items' => ['views/login', 'views/partials/guest']])->assertSuccessful();

    expect(resource_path('views/vendor/admin/login.blade.php'))->toBeFile()
        ->and(resource_path('views/vendor/admin/partials/guest/header.blade.php'))->toBeFile()
        ->and(resource_path('views/vendor/admin/partials/guest/brand.blade.php'))->toBeFile()
        ->and(resource_path('views/vendor/admin/register.blade.php'))->not->toBeFile();
});

it('records what it published', function () {
    artisan('admin:publish', ['items' => ['views/login', 'fields/text']]);

    $manifest = json_decode(File::get(resource_path(PublishCommand::MANIFEST)), true);

    expect($manifest)->toHaveKeys(['resources/views/vendor/admin/login.blade.php', 'resources/admin/fields/TextField.vue'])
        ->and($manifest['resources/views/vendor/admin/login.blade.php'])->toBe(sha1_file(resource_path('views/vendor/admin/login.blade.php')));
});

it('shows whether a published copy is unchanged or customised', function () {
    artisan('admin:publish', ['items' => ['views/login', 'views/register']]);
    File::put(resource_path('views/vendor/admin/register.blade.php'), 'customised');

    artisan('admin:publish', ['--list' => true])
        ->expectsOutputToContain('published, unchanged')
        ->expectsOutputToContain('customised')
        ->doesntExpectOutputToContain('changed in the package')
        ->assertSuccessful();
});

it('warns when the package changed a file since it was published', function () {
    artisan('admin:publish', ['items' => ['views/login']]);
    File::put(resource_path('views/vendor/admin/login.blade.php'), 'customised');
    File::put(resource_path(PublishCommand::MANIFEST), json_encode(['resources/views/vendor/admin/login.blade.php' => sha1('an older package version')]));

    artisan('admin:publish', ['--list' => true])
        ->expectsOutputToContain('changed in the package')
        ->expectsOutputToContain('publish again with --force')
        ->assertSuccessful();
});

it('keeps the recorded version of a kept file', function () {
    artisan('admin:publish', ['items' => ['views/login']]);
    File::put(resource_path(PublishCommand::MANIFEST), json_encode(['resources/views/vendor/admin/login.blade.php' => 'older']));

    artisan('admin:publish', ['items' => ['views/login']]);

    expect(json_decode(File::get(resource_path(PublishCommand::MANIFEST)), true))
        ->toBe(['resources/views/vendor/admin/login.blade.php' => 'older']);
});

it('publishes one view and nothing else', function () {
    artisan('admin:publish', ['items' => ['views/login']])->assertSuccessful();

    expect(resource_path('views/vendor/admin/login.blade.php'))->toBeFile()
        ->and(resource_path('views/vendor/admin/register.blade.php'))->not->toBeFile();
});

it('publishes a nested view', function () {
    artisan('admin:publish', ['items' => ['views/layouts/guest']])->assertSuccessful();

    expect(resource_path('views/vendor/admin/layouts/guest.blade.php'))->toBeFile();
});

it('publishes a whole group', function () {
    artisan('admin:publish', ['items' => ['views']])->assertSuccessful();

    expect(File::allFiles(resource_path('views/vendor/admin')))->toHaveCount(count(File::allFiles(__DIR__.'/../../../resources/views')));
});

it('uses a published view instead of the package one', function () {
    artisan('admin:publish', ['items' => ['views/login']]);
    File::put(resource_path('views/vendor/admin/login.blade.php'), 'custom login page');

    usePublishedViews();

    Pest\Laravel\get(route('admin.login'))->assertSee('custom login page');
});

it('uses a published partial on every auth page', function () {
    artisan('admin:publish', ['items' => ['views/partials/guest/brand', 'views/partials/guest/footer']]);
    File::put(resource_path('views/vendor/admin/partials/guest/brand.blade.php'), '<img src="/logo.svg" alt="Acme">');
    File::put(resource_path('views/vendor/admin/partials/guest/footer.blade.php'), '<footer>Acme Ltd</footer>');
    usePublishedViews();

    Pest\Laravel\get(route('admin.login'))->assertSee('alt="Acme"', false)->assertSee('Acme Ltd');
    Pest\Laravel\get(route('admin.password.request'))->assertSee('alt="Acme"', false);
});

it('uses a published auth component', function () {
    artisan('admin:publish', ['items' => ['views/components/auth/button']]);
    File::put(resource_path('views/vendor/admin/components/auth/button.blade.php'), '<button type="submit" class="acme-button">{{ $slot }}</button>');
    usePublishedViews();

    Pest\Laravel\get(route('admin.login'))->assertSee('class="acme-button"', false)->assertSee('Log in');
});

it('adds published head tags to the app and the auth pages', function () {
    artisan('admin:publish', ['items' => ['views/partials/head']]);
    File::put(resource_path('views/vendor/admin/partials/head.blade.php'), '<link rel="icon" href="/acme.ico">');
    usePublishedViews();

    Pest\Laravel\get(route('admin.login'))->assertSee('href="/acme.ico"', false);
});

it('publishes one language file', function () {
    artisan('admin:publish', ['items' => ['lang/ui']])->assertSuccessful();

    expect(lang_path('vendor/admin/en/ui.php'))->toBeFile()
        ->and(lang_path('vendor/admin/en/auth.php'))->not->toBeFile();
});

it('publishes the config', function () {
    artisan('admin:publish', ['items' => ['config']])->assertSuccessful();

    expect(config_path('admin.php'))->toBeFile();
});

it('keeps an existing file', function () {
    artisan('admin:publish', ['items' => ['views/login']]);
    File::put(resource_path('views/vendor/admin/login.blade.php'), 'customised');

    artisan('admin:publish', ['items' => ['views/login']])
        ->expectsOutputToContain('Use --force')
        ->assertSuccessful();

    expect(File::get(resource_path('views/vendor/admin/login.blade.php')))->toBe('customised');
});

it('overwrites with the force option', function () {
    artisan('admin:publish', ['items' => ['views/login']]);
    File::put(resource_path('views/vendor/admin/login.blade.php'), 'customised');

    artisan('admin:publish', ['items' => ['views/login'], '--force' => true])->assertSuccessful();

    expect(File::get(resource_path('views/vendor/admin/login.blade.php')))->not->toBe('customised');
});

it('fails for an unknown item', function () {
    artisan('admin:publish', ['items' => ['views/missing']])
        ->expectsOutputToContain('Nothing to publish')
        ->assertFailed();
});

it('cannot reach outside the package', function () {
    artisan('admin:publish', ['items' => ['../../.env']])->assertFailed();
});

it('sets up the build when a field is published', function () {
    artisan('admin:publish', ['items' => ['fields/text']])
        ->expectsOutputToContain('npx vite build --config resources/admin/vite.config.js')
        ->assertSuccessful();

    expect(resource_path('admin/fields/TextField.vue'))->toBeFile()
        ->and(resource_path('admin/vite.config.js'))->toBeFile()
        ->and(File::get(resource_path('admin/index.js')))->toBe(File::get(__DIR__.'/../../../stubs/custom/index.js'));
});

it('finds published components by file name, so the entry file never changes', function () {
    artisan('admin:publish', ['items' => ['fields/text']]);
    File::append(resource_path('admin/index.js'), "window.Admin.slot('sidebar.after-nav', Links);\n");
    $entry = File::get(resource_path('admin/index.js'));

    artisan('admin:publish', ['items' => ['fields/belongs-to', 'parts/sidebar']]);
    artisan('admin:publish', ['items' => ['fields/text'], '--force' => true]);

    expect(File::get(resource_path('admin/index.js')))->toBe($entry)
        ->toContain("import.meta.glob('./fields/*Field.vue'")
        ->toContain("import.meta.glob('./parts/*Part.vue'");
});

it('recreates a deleted entry file when a kept component is published again', function () {
    artisan('admin:publish', ['items' => ['fields/text']]);
    File::delete([resource_path('admin/index.js'), resource_path('admin/vite.config.js')]);

    artisan('admin:publish', ['items' => ['fields/text']])
        ->expectsOutputToContain('Kept')
        ->assertSuccessful();

    expect(resource_path('admin/index.js'))->toBeFile()
        ->and(resource_path('admin/vite.config.js'))->toBeFile();
});

it('adds components to an entry file that lists each one, and explains how to switch', function () {
    File::ensureDirectoryExists(resource_path('admin'));
    File::put(resource_path('admin/index.js'), "import TextField from './fields/TextField.vue';\nwindow.Admin.field('text', TextField);\n");

    artisan('admin:publish', ['items' => ['fields/belongs-to', 'parts/sidebar']])
        ->expectsOutputToContain('lists each component')
        ->assertSuccessful();

    artisan('admin:publish', ['items' => ['parts/sidebar'], '--force' => true]);

    expect(File::get(resource_path('admin/index.js')))
        ->toContain("window.Admin.field('text', TextField);")
        ->toContain("window.Admin.field('belongs-to', BelongsToField);")
        ->not->toContain('import.meta.glob')
        ->and(substr_count(File::get(resource_path('admin/index.js')), "window.Admin.part('sidebar', SidebarPart);"))->toBe(1);
});

it('names components in the entry file as the command names them', function () {
    $entry = File::get(__DIR__.'/../../../stubs/custom/index.js');

    expect($entry)->toContain("registerAll(fields, 'Field', window.Admin.field);")
        ->toContain("registerAll(parts, 'Part', window.Admin.part);")
        ->toContain("name.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()");

    foreach (['BelongsToMany' => 'belongs-to-many', 'FileManager' => 'file-manager', 'DetailHeader' => 'detail-header', 'Text' => 'text'] as $component => $name) {
        expect(strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $component)))->toBe($name)
            ->and(Str::kebab($component))->toBe($name);
    }
});

it('does not offer fields that depend on a separately built file', function () {
    artisan('admin:publish', ['items' => ['fields/rich-text']])->assertFailed();

    expect(resource_path('admin/fields/RichTextField.vue'))->not->toBeFile();
});

it('removes every internal import from every published field', function () {
    artisan('admin:publish', ['items' => ['fields']])->assertSuccessful();

    $published = File::files(resource_path('admin/fields'));

    expect($published)->toHaveCount(count(File::glob(__DIR__.'/../../../resources/js/fields/*Field.vue')) - count(PublishCommand::UNPUBLISHABLE_FIELDS));

    foreach ($published as $field) {
        expect($field->getContents())
            ->not->toContain("from '@/")
            ->not->toContain('vue-router')
            ->not->toContain('ApiError')
            ->toContain('window.Admin');
    }

    expect(File::get(resource_path('admin/fields/DateField.vue')))->toContain('<AppDatePicker')
        ->and(File::get(resource_path('admin/fields/SelectField.vue')))->toContain('<AppSelect')
        ->and(File::get(resource_path('admin/fields/BelongsToField.vue')))->toContain(' relationOptionPage(props.field');
});

it('lists the screen parts with their descriptions', function () {
    artisan('admin:publish', ['--list' => true])
        ->expectsOutputToContain('The sidebar, with the app name, the resource menu with its groups, and the user and Log out at the bottom')
        ->expectsOutputToContain('parts/form-footer')
        ->assertSuccessful();
});

it('publishes a screen part with the build set up', function () {
    artisan('admin:publish', ['items' => ['parts/sidebar']])
        ->expectsOutputToContain('npx vite build --config resources/admin/vite.config.js')
        ->assertSuccessful();

    expect(resource_path('admin/parts/SidebarPart.vue'))->toBeFile()
        ->and(resource_path('admin/vite.config.js'))->toBeFile()
        ->and(File::get(resource_path('admin/index.js')))->toContain("import.meta.glob('./parts/*Part.vue'");
});

it('takes every import of every published part from window.Admin', function () {
    artisan('admin:publish', ['items' => ['parts']])->assertSuccessful();

    preg_match('/Admin: \{(.*?)\n        \};/s', File::get(__DIR__.'/../../../resources/js/types.ts'), $declaration);
    preg_match_all('/^\s+(\w+):/m', $declaration[1], $publicMembers);

    $published = File::files(resource_path('admin/parts'));

    expect($published)->toHaveCount(count(File::glob(__DIR__.'/../../../resources/js/parts/*Part.vue')));

    foreach ($published as $part) {
        $contents = $part->getContents();

        expect($contents)->not->toContain("from '@/")->not->toContain("from 'vue-router'");

        preg_match('/^const \{ (.+) \} = window\.Admin;$/m', $contents, $members);

        expect($members)->not->toBeEmpty("{$part->getFilename()} takes nothing from window.Admin");

        foreach (explode(', ', $members[1]) as $member) {
            expect($publicMembers[1])->toContain($member);
        }
    }

    expect(File::get(resource_path('admin/parts/TopbarPart.vue')))->toContain('const { AppGlobalSearch, AppSlot, AppSystemInfo, LocaleSwitcher, RouterLink, icon, t } = window.Admin;')
        ->and(File::get(resource_path('admin/parts/FormTabsPart.vue')))->toContain("import { computed, nextTick } from 'vue';\nconst { AppSelect, t } = window.Admin;");
});

it('publishes a widget that takes its imports from window.Admin and registers by file name', function () {
    artisan('admin:publish', ['--list' => true])
        ->expectsOutputToContain('The metric card: one number, its change on the previous period, and a range choice')
        ->assertSuccessful();

    artisan('admin:publish', ['items' => ['widgets/metric']])->assertSuccessful();

    preg_match('/Admin: \{(.*?)\n        \};/s', File::get(__DIR__.'/../../../resources/js/types.ts'), $declaration);
    preg_match_all('/^\s+(\w+):/m', $declaration[1], $publicMembers);

    $contents = File::get(resource_path('admin/widgets/MetricWidget.vue'));

    expect($contents)->not->toContain("from '@/")->not->toContain("from 'vue-router'")
        ->toContain("import { computed } from 'vue';\nconst { AppSelect, RouterLink, formatNumber, icon, t } = window.Admin;")
        ->and(File::get(resource_path('admin/index.js')))->toContain("registerAll(widgets, 'Widget', window.Admin.widget);");

    foreach (['AppSelect', 'RouterLink', 'formatNumber', 'icon', 't', 'widget'] as $member) {
        expect($publicMembers[1])->toContain($member);
    }
});

it('takes every import of every published widget from window.Admin', function () {
    artisan('admin:publish', ['items' => ['widgets']])->assertSuccessful();

    preg_match('/Admin: \{(.*?)\n        \};/s', File::get(__DIR__.'/../../../resources/js/types.ts'), $declaration);
    preg_match_all('/^\s+(\w+):/m', $declaration[1], $publicMembers);

    $published = File::files(resource_path('admin/widgets'));

    expect($published)->toHaveCount(count(File::glob(__DIR__.'/../../../resources/js/widgets/*Widget.vue')));

    foreach ($published as $widget) {
        $contents = $widget->getContents();

        expect($contents)->not->toContain("from '@/")->not->toContain("from 'vue-router'");

        preg_match('/^const \{ (.+) \} = window\.Admin;$/m', $contents, $members);

        foreach (explode(', ', $members[1]) as $member) {
            expect($publicMembers[1])->toContain($member);
        }
    }

    expect(File::get(resource_path('admin/widgets/TrendWidget.vue')))->toContain('const { AppChart, AppSelect, formatNumber, icon, t } = window.Admin;');
});

it('adds a widget to an entry file that lists each component', function () {
    File::ensureDirectoryExists(resource_path('admin'));
    File::put(resource_path('admin/index.js'), "import TextField from './fields/TextField.vue';\nwindow.Admin.field('text', TextField);\n");

    artisan('admin:publish', ['items' => ['widgets/metric']])->assertSuccessful();

    expect(File::get(resource_path('admin/index.js')))
        ->toContain("import MetricWidget from './widgets/MetricWidget.vue';\nwindow.Admin.widget('metric', MetricWidget);");
});

it('loads compiled custom fields automatically', function () {
    File::ensureDirectoryExists(resource_path('admin/dist'));
    File::put(resource_path('admin/dist/custom.js'), 'custom');
    File::put(resource_path('admin/dist/custom.css'), '.custom {}');

    expect(Admin::scriptUrls()[0] ?? '')->toContain('plugins/scripts/custom')
        ->and(Admin::styleUrls()[0] ?? '')->toContain('plugins/styles/custom');
});

it('loads nothing when no custom fields are built', function () {
    expect(Admin::scriptUrls())->toBe([])
        ->and(Admin::styleUrls())->toBe([]);
});
