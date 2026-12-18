<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\TwoFactor\TwoFactor;

/**
 * Turns off the second login step for an admin who lost their phone and their recovery codes.
 */
class ResetTwoFactorCommand extends Command
{
    /** @var string */
    protected $signature = 'admin:reset-two-factor {email : The email address of the admin user}';

    /** @var string */
    protected $description = 'Turn off two-factor authentication for an admin user, so they can log in with their password';

    public function handle(): int
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');
        $email = (string) $this->argument('email');
        $user = $userModel::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error("No admin user has the email [{$email}].");

            return self::FAILURE;
        }

        if (TwoFactor::methodOf($user) === null) {
            $this->components->info("Two-factor authentication is already off for [{$email}].");

            return self::SUCCESS;
        }

        TwoFactor::disable($user);

        $this->components->info("Turned off two-factor authentication for [{$email}]. They can turn it on again from their account page.");

        return self::SUCCESS;
    }
}
