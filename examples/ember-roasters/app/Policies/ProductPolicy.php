<?php

namespace App\Policies;

use App\Models\Product;
use WebtopUs\Admin\Models\AdminUser;

class ProductPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return true;
    }

    public function view(AdminUser $user, Product $product): bool
    {
        return true;
    }

    public function create(AdminUser $user): bool
    {
        return true;
    }

    public function update(AdminUser $user, Product $product): bool
    {
        return true;
    }

    public function delete(AdminUser $user, Product $product): bool
    {
        return true;
    }

    public function restore(AdminUser $user, Product $product): bool
    {
        return true;
    }

    public function forceDelete(AdminUser $user, Product $product): bool
    {
        return true;
    }
}
