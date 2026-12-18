<?php

namespace App\Policies;

use App\Models\Category;
use WebtopUs\Admin\Models\AdminUser;

class CategoryPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return true;
    }

    public function view(AdminUser $user, Category $category): bool
    {
        return true;
    }

    public function create(AdminUser $user): bool
    {
        return true;
    }

    public function update(AdminUser $user, Category $category): bool
    {
        return true;
    }

    public function delete(AdminUser $user, Category $category): bool
    {
        return true;
    }
}
