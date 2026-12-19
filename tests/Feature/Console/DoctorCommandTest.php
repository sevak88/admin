<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Tests\Fixtures\DoctorPostResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostPolicy;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\RepeatedFilterResource;
use WebtopUs\Admin\Tests\Fixtures\Shop;
use WebtopUs\Admin\Tests\Fixtures\ShopResource;
use WebtopUs\Admin\Tests\Fixtures\ViewedPostResource;

use function Pest\Laravel\artisan;

/**
 * Run admin:doctor --json and return its checks keyed by check key, with the exit code.
 *
 * @return array{exit: int, report: array<string, mixed>, checks: array<string, array<string, mixed>>}
 */
function runDoctor(array $options = []): array
{
    $exit = Artisan::call('admin:doctor', ['--json' => true, ...$options]);
    $report = json_decode(Artisan::output(), true);

    return [
        'exit' => $exit,
        'report' => $report,
        'checks' => collect($report['checks'])->keyBy('key')->all(),
    ];
}

/**
 * @param  array<string, mixed>  $check
 */
function findingMessages(array $check): string
{
    return implode("\n", array_column($check['findings'], 'message'));
}

beforeEach(function () {
    File::copyDirectory(dirname(__DIR__, 3).'/dist', public_path('vendor/admin'));
});

afterEach(function () {
    File::deleteDirectory(public_path('vendor/admin'));
    removeAgentFiles();
});

it('passes a healthy set-up', function () {
    configureHostApplication();
    createAdminUser();
    Gate::define('viewAdmin', fn (): bool => true);

    $result = runDoctor();

    expect($result['exit'])->toBe(0)
        ->and($result['report']['errors'])->toBe(0)
        ->and($result['report']['warnings'])->toBe(0)
        ->and($result['checks']['resource:posts']['passed'])->toBeTrue();
});

it('shows each check and says when nothing is wrong', function () {
    configureHostApplication();
    createAdminUser();
    Gate::define('viewAdmin', fn (): bool => true);

    artisan('admin:doctor')
        ->expectsOutputToContain('The compiled assets are published and current')
        ->expectsOutputToContain(PostResource::class)
        ->expectsOutputToContain('No problems found.')
        ->assertSuccessful();
});

it('fails when the assets are not published', function () {
    File::deleteDirectory(public_path('vendor/admin'));
    configureHostApplication();

    $result = runDoctor();

    expect($result['exit'])->toBe(1)
        ->and(findingMessages($result['checks']['assets']))->toContain('not published');
});

it('warns when the published assets are from another version', function () {
    File::put(public_path('vendor/admin/admin.js'), '// an older build');
    configureHostApplication();

    $check = runDoctor()['checks']['assets'];

    expect($check['findings'][0]['severity'])->toBe('warning')
        ->and($check['findings'][0]['message'])->toContain('admin.js');
});

it('reports a model without a policy as an error', function () {
    Admin::resources([PostResource::class]);

    $result = runDoctor();

    expect($result['exit'])->toBe(1)
        ->and(findingMessages($result['checks']['resource:posts']))->toContain(Post::class.' has no policy');
});

it('accepts a model without a policy when roles grant access', function () {
    config()->set('admin.roles.enabled', true);
    Admin::resources([PostResource::class]);

    expect(runDoctor()['checks']['resource:posts']['passed'])->toBeTrue();
});

it('warns about policy methods the admin needs', function () {
    Gate::policy(Post::class, MissingDeletePolicy::class);
    Admin::resources([PostResource::class]);

    $check = runDoctor()['checks']['resource:posts'];

    expect($check['findings'][0]['severity'])->toBe('warning')
        ->and($check['findings'][0]['message'])->toContain('has no update, delete method');
});

it('reports sorted columns and relationships the model lacks', function () {
    Gate::policy(Post::class, PostPolicy::class);
    Admin::resources([PostResource::class, DoctorPostResource::class]);

    $messages = findingMessages(runDoctor()['checks']['resource:doctor-posts']);

    expect($messages)->toContain('has no column rank')
        ->and($messages)->toContain('needs a author() relationship');
});

it('reports a resource whose definition throws, without hiding the others', function () {
    Gate::policy(Post::class, PostPolicy::class);
    Admin::resources([PostResource::class, RepeatedFilterResource::class]);

    $checks = runDoctor()['checks'];

    expect(findingMessages($checks['resource:repeated-filter-posts']))->toContain('Two filters share the key [is_archived]')
        ->and($checks['resource:posts']['passed'])->toBeTrue();
});

it('warns when there is no admin, or the gate refuses them', function () {
    configureHostApplication();

    expect(findingMessages(runDoctor()['checks']['admins']))->toContain('no admin account');

    createAdminUser();
    Gate::define('viewAdmin', fn (): bool => false);

    expect(findingMessages(runDoctor()['checks']['admins']))->toContain('viewAdmin gate refuses');
});

it('reports roles with no super admin', function () {
    config()->set('admin.roles.enabled', true);
    createAdminUser();

    expect(findingMessages(runDoctor()['checks']['roles']))->toContain('no admin has a super role');
});

it('fails on warnings only with --strict', function () {
    configureHostApplication();

    expect(runDoctor()['exit'])->toBe(0)
        ->and(runDoctor(['--strict' => true])['exit'])->toBe(1);
});

it('warns when the AI agent files are from another version', function () {
    configureHostApplication();
    artisan('admin:ai', ['--agent' => ['claude']])->assertSuccessful();

    expect(runDoctor()['checks']['ai']['passed'])->toBeTrue();

    File::put(base_path('.claude/skills/webtop-us-admin/SKILL.md'), 'an older skill');

    expect(findingMessages(runDoctor()['checks']['ai']))->toContain('.claude/skills/webtop-us-admin');
});

it('warns about host files that still use the old Sevak88\\Admin classes', function () {
    configureHostApplication();

    expect(runDoctor()['checks']['namespace']['passed'])->toBeTrue();

    File::ensureDirectoryExists(app_path('Admin'));
    File::put(app_path('Admin/LegacyPostResource.php'), "<?php\n\nnamespace App\\Admin;\n\nuse Sevak88\\Admin\\Resource;\n");

    try {
        expect(findingMessages(runDoctor()['checks']['namespace']))
            ->toContain('1 file names the old Sevak88\\Admin classes')
            ->toContain('app/Admin/LegacyPostResource.php');
    } finally {
        File::deleteDirectory(app_path('Admin'));
    }
});

/**
 * Lets admins view and create posts, but has no update or delete method.
 */
class MissingDeletePolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(): bool
    {
        return true;
    }

    public function create(): bool
    {
        return true;
    }
}

describe('views', function () {
    beforeEach(function () {
        configureHostApplication();
        Admin::resources([ViewedPostResource::class]);
    });

    afterEach(function () {
        ViewedPostResource::$views = [];
        File::deleteDirectory(resource_path('admin'));
    });

    it('fails on a Blade view that does not exist and warns about a missing component', function () {
        ViewedPostResource::$views = ['show' => 'nowhere.show', 'edit' => 'posts/Edit.vue'];

        $check = runDoctor()['checks']['resource:viewed-posts'];

        expect(array_column($check['findings'], 'severity'))->toBe(['error', 'warning'])
            ->and(findingMessages($check))->toContain('[nowhere.show]')->toContain('[posts/Edit.vue]');
    });

    it('warns when the entry file does not register views', function () {
        ViewedPostResource::$views = ['edit' => 'posts/Edit.vue'];
        artisan('admin:view', ['path' => 'posts/Edit.vue'])->assertSuccessful();

        expect(runDoctor()['checks']['resource:viewed-posts']['passed'])->toBeTrue();

        File::put(resource_path('admin/index.js'), '// older');

        expect(findingMessages(runDoctor()['checks']['resource:viewed-posts']))->toContain('does not register the views folder');
    });

    it('reports a key that is not a screen', function () {
        ViewedPostResource::$views = ['view' => 'posts.screen'];

        expect(findingMessages(runDoctor()['checks']['resource:viewed-posts']))->toContain('has no screen [view]');
    });
});

describe('backups', function () {
    beforeEach(function () {
        configureHostApplication();
        config()->set('admin.backups.enabled', true);
        config()->set('backup.backup.destination.disks', ['local']);
        config()->set('queue.default', 'database');
    });

    it('passes while off, or with known disks and a real queue', function () {
        expect(runDoctor()['checks']['backups']['passed'])->toBeTrue();

        config()->set(['admin.backups.enabled' => false, 'backup.backup.destination.disks' => ['nowhere']]);

        expect(runDoctor()['checks']['backups']['passed'])->toBeTrue();
    });

    it('reports a backup disk the app does not define', function () {
        config()->set('backup.backup.destination.disks', ['local', 'nowhere']);

        expect(findingMessages(runDoctor()['checks']['backups']))->toContain('names the disk [nowhere]');
    });

    it('warns that backups on the sync connection run while the admin waits', function () {
        config()->set('admin.backups.connection', 'sync');

        expect(findingMessages(runDoctor()['checks']['backups']))->toContain('sync queue connection');
    });
});

describe('turnstile', function () {
    beforeEach(function () {
        configureHostApplication();
        config()->set('admin.turnstile.site_key', 'site-key');
        config()->set('admin.turnstile.secret_key', 'secret-key');
    });

    afterEach(fn () => File::deleteDirectory(resource_path('views/vendor')));

    it('passes with both keys, or neither', function () {
        expect(runDoctor()['checks']['turnstile']['passed'])->toBeTrue();

        config()->set(['admin.turnstile.site_key' => null, 'admin.turnstile.secret_key' => null]);

        expect(runDoctor()['checks']['turnstile']['passed'])->toBeTrue();
    });

    it('fails with one key, and names the other', function () {
        config()->set('admin.turnstile.secret_key', null);

        expect(findingMessages(runDoctor()['checks']['turnstile']))->toContain('ADMIN_TURNSTILE_SECRET_KEY is empty');
    });

    it('fails on an unknown page', function () {
        config()->set('admin.turnstile.pages', ['login', 'signin']);

        expect(findingMessages(runDoctor()['checks']['turnstile']))->toContain('not pages: signin');
    });

    it('fails on test keys in production only', function () {
        config()->set('admin.turnstile.secret_key', '1x0000000000000000000000000000000AA');

        expect(runDoctor()['checks']['turnstile']['passed'])->toBeTrue();

        app()->detectEnvironment(fn (): string => 'production');

        expect(findingMessages(runDoctor()['checks']['turnstile']))->toContain('test keys');
    });

    it('fails on a published page from before the check, which would lock everyone out', function () {
        File::ensureDirectoryExists(resource_path('views/vendor/admin'));
        File::put(resource_path('views/vendor/admin/login.blade.php'), '<form></form>');

        expect(findingMessages(runDoctor()['checks']['turnstile']))->toContain('nobody can send its form');

        File::put(resource_path('views/vendor/admin/login.blade.php'), '<x-admin::auth.turnstile page="login" />');

        expect(runDoctor()['checks']['turnstile']['passed'])->toBeTrue();
    });
});

it('passes the maps check without map fields, whatever the providers say', function () {
    configureHostApplication();
    config()->set('admin.maps.providers.osm.geocoder', null);

    expect(runDoctor()['checks']['maps']['passed'])->toBeTrue();
});

describe('maps', function () {
    beforeEach(function () {
        configureHostApplication();
        Admin::resources([ShopResource::class]);
        Gate::policy(Shop::class, OpenPolicy::class);
        config()->set(['admin.maps.providers.google.key' => 'server-key', 'admin.maps.providers.google.browser_key' => 'browser-key']);
    });

    it('passes when every provider in use is set up', function () {
        expect(runDoctor()['checks']['maps']['passed'])->toBeTrue();
    });

    it('does not ask for a server key when no field searches with Google', function () {
        config()->set('admin.maps.providers.google.key', null);

        expect(runDoctor()['checks']['maps']['passed'])->toBeTrue();
    });

    it('fails on a missing Google key, an unknown provider, no geocoder and tiles without a place for the tile', function (array $config, string $message) {
        config()->set($config);

        expect(findingMessages(runDoctor()['checks']['maps']))->toContain($message);
    })->with([
        'no server key for a field that searches' => [['admin.maps.provider' => 'google', 'admin.maps.providers.google.key' => null], 'has no server key'],
        'no browser key' => [['admin.maps.providers.google.browser_key' => null], 'has no browser key'],
        'an unknown default' => [['admin.maps.provider' => 'mapbox'], 'No map provider is named [mapbox]'],
        'no geocoder' => [['admin.maps.providers.osm.geocoder' => 'nowhere'], 'names no geocoder'],
        'tiles without {z}' => [['admin.maps.providers.osm.tiles' => 'https://tiles.example.test/map.png'], 'has no {z}'],
    ]);
});
