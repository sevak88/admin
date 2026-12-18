<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Roles\HoldsAdminRoles;
use WebtopUs\Admin\Roles\Roles;

/**
 * Prepares roles before admin.roles is turned on: a super admin role, given to every
 * admin while nobody has one, because they could do everything before.
 *
 * Safe to run again. Once someone holds a super role, it only gives it to --email.
 */
class RolesCommand extends Command
{
    /** @var string */
    protected $signature = 'admin:roles
                            {--email=* : Also give the super admin role to the admin user with this email}';

    /** @var string */
    protected $description = 'Create the super admin role, and give it to the current admins so nobody is locked out when roles are turned on';

    public function handle(): int
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');

        if (! is_subclass_of($userModel, HoldsAdminRoles::class)) {
            $this->components->error("[{$userModel}] must implement ".HoldsAdminRoles::class.' and use the HasAdminRoles trait.');

            return self::FAILURE;
        }

        if (! Roles::hasTables()) {
            $this->components->error('The roles tables do not exist yet. Run: php artisan migrate');

            return self::FAILURE;
        }

        /** @var list<string> $emails */
        $emails = $this->option('email');
        $users = $userModel::query()->whereIn('email', $emails)->get();

        foreach (array_diff($emails, $users->pluck('email')->all()) as $email) {
            $this->components->error("No admin user has the email [{$email}].");

            return self::FAILURE;
        }

        $role = Roles::superRole();
        $this->components->task("The super admin role is [{$role->name}]");

        if (Roles::superAdminKeys() === []) {
            $users = $userModel::query()->get();
        }

        foreach ($users as $user) {
            Roles::giveSuperRole($user);
            $this->components->task("Gave [{$role->name}] to [{$user->getAttribute('email')}]");
        }

        if (! Roles::isEnabled()) {
            $this->components->info('Turn roles on with ADMIN_ROLES=true in .env, or admin.roles.enabled in config/admin.php.');
        }

        return self::SUCCESS;
    }
}
