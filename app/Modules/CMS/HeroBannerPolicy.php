<?php

namespace App\Modules\CMS;

use App\Filament\StaffUser;

class HeroBannerPolicy
{
    public function viewAny(StaffUser $staff): bool
    {
        return $staff->allows('brand_admin');
    }

    public function create(StaffUser $staff): bool
    {
        return $this->viewAny($staff);
    }

    public function update(StaffUser $staff, HeroBanner $banner): bool
    {
        return $this->viewAny($staff) && (int) $staff->brand_id === (int) $banner->brand_id;
    }
}
