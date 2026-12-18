<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use WebtopUs\Admin\Roles\HoldsAdminRoles;
use WebtopUs\Admin\Roles\Roles;

class MakeUserCommand extends Command
{
    /** @var string */
    protected $signature = 'admin:make-user
                            {--name= : The name of the admin user}
                            {--email= : The email address of the admin user}
                            {--password= : The password (omit this to be prompted)}
                            {--super : Give the user the super admin role}';

    /** @var string */
    protected $description = 'Create a user who can log in to the admin';

    public function handle(): int
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');

        $attributes = [
            'name' => $this->option('name') ?? $this->ask('Name'),
            'email' => $this->option('email') ?? $this->ask('Email'),
            'password' => $this->option('password') ?? $this->secret('Password'),
        ];

        $validator = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique((new $userModel)->getTable(), 'email')],
            'password' => ['required', 'string', Password::min(8)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = $userModel::query()->create($validator->validated());

        if ($user instanceof MustVerifyEmail) {
            $user->markEmailAsVerified();
        }

        $this->giveSuperRoleIfNeeded($user);

        $this->components->info("Created admin user [{$attributes['email']}].");

        return self::SUCCESS;
    }

    /**
     * With --super, or for the very first account, so a new install can always manage roles.
     *
     * Only the first account: on an install with other admins, admin:roles gives the role to all of them.
     */
    private function giveSuperRoleIfNeeded(Model $user): void
    {
        if (! $user instanceof HoldsAdminRoles || ! Roles::hasTables()) {
            if ($this->option('super')) {
                $this->components->warn('Roles are not set up, so no role was given. Run: php artisan migrate');
            }

            return;
        }

        $isFirstAccount = ! $user->newQuery()->whereKeyNot($user->getKey())->exists();

        if ($this->option('super') || $isFirstAccount) {
            Roles::giveSuperRole($user);
            $this->components->info("Gave [{$user->getAttribute('email')}] the super admin role.");
        }
    }
}
