<?php

namespace App\Policies;

use App\Models\Banner;
use WebtopUs\Admin\Models\AdminUser;

class BannerPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return true;
    }

    public function view(AdminUser $user, Banner $banner): bool
    {
        return true;
    }

    public function create(AdminUser $user): bool
    {
        return true;
    }

    public function update(AdminUser $user, Banner $banner): bool
    {
        return true;
    }

    public function delete(AdminUser $user, Banner $banner): bool
    {
        return true;
    }
}
