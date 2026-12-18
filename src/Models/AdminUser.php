<?php

namespace WebtopUs\Admin\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use WebtopUs\Admin\Models\Concerns\HasAdminRoles;
use WebtopUs\Admin\Notifications\VerifyAdminEmail;
use WebtopUs\Admin\Roles\HoldsAdminRoles;

class AdminUser extends Authenticatable implements HoldsAdminRoles, MustVerifyEmail
{
    use HasAdminRoles;
    use Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyAdminEmail);
    }
}
