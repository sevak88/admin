<?php

namespace App\Policies;

use App\Models\Customer;
use WebtopUs\Admin\Models\AdminUser;

class CustomerPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return true;
    }

    public function view(AdminUser $user, Customer $customer): bool
    {
        return true;
    }

    public function create(AdminUser $user): bool
    {
        return true;
    }

    public function update(AdminUser $user, Customer $customer): bool
    {
        return true;
    }

    public function delete(AdminUser $user, Customer $customer): bool
    {
        return true;
    }
}
