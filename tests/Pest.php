<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostPolicy;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\ProductResource;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Configure the host application the way an installed project would.
 */
function configureHostApplication(): void
{
    Gate::define('viewAdmin', fn (User $user): bool => $user->isAdmin());
    Gate::policy(Post::class, PostPolicy::class);

    Admin::resources([PostResource::class]);
}

/**
 * Register the resources that use every field type.
 */
function configureCatalog(): void
{
    configureHostApplication();

    Gate::policy(Product::class, OpenPolicy::class);
    Gate::policy(Category::class, OpenPolicy::class);

    Admin::resources([ProductResource::class, CategoryResource::class]);
}

function createAdminUser(string $email = 'admin@example.test', string $password = 'correct-password'): AdminUser
{
    $adminUser = AdminUser::query()->create([
        'name' => 'Admin',
        'email' => $email,
        'password' => $password,
    ]);

    $adminUser->markEmailAsVerified();

    return $adminUser;
}

/**
 * Give the admin a new role with these permissions, or a super role.
 *
 * @param  list<string>  $permissions
 */
function giveRole(AdminUser $adminUser, array $permissions = [], bool $isSuper = false, ?string $name = null): AdminRole
{
    $role = AdminRole::query()->create([
        'name' => $name ?? 'Role '.(AdminRole::query()->count() + 1),
        'is_super' => $isSuper,
        'permissions' => $permissions,
    ]);

    $adminUser->adminRoles()->attach($role);
    $adminUser->unsetRelation('adminRoles');

    return $role;
}

/**
 * Remove everything the command can write, because the Testbench skeleton is shared.
 */
function removeAgentFiles(): void
{
    foreach (['AGENTS.md', 'CLAUDE.md', 'GEMINI.md'] as $file) {
        File::delete(base_path($file));
    }

    foreach (['.agents', '.claude', '.github', '.cursor', '.gemini', '.junie', '.kiro', '.codex'] as $folder) {
        File::deleteDirectory(base_path($folder));
    }
}
