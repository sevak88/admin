<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Sevak88\Admin\Facades\Admin;
use Sevak88\Admin\Tests\Fixtures\DoctorPostResource;
use Sevak88\Admin\Tests\Fixtures\Post;
use Sevak88\Admin\Tests\Fixtures\PostPolicy;
use Sevak88\Admin\Tests\Fixtures\PostResource;
use Sevak88\Admin\Tests\Fixtures\RepeatedFilterResource;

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

    File::put(base_path('.claude/skills/sevak88-admin/SKILL.md'), 'an older skill');

    expect(findingMessages(runDoctor()['checks']['ai']))->toContain('.claude/skills/sevak88-admin');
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
