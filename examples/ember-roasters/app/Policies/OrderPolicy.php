<?php

namespace App\Policies;

use App\Models\Order;
use WebtopUs\Admin\Models\AdminUser;

class OrderPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return true;
    }

    public function view(AdminUser $user, Order $order): bool
    {
        return true;
    }

    public function create(AdminUser $user): bool
    {
        return true;
    }

    public function update(AdminUser $user, Order $order): bool
    {
        return true;
    }

    public function delete(AdminUser $user, Order $order): bool
    {
        return true;
    }
}
