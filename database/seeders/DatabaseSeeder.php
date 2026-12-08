<?php

namespace Database\Seeders;

use App\Modules\Brand\Brand;
use App\Modules\CMS\HeroBanner;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['tamizhan' => 'Tamizhan Matrimony', 'indianmatrimony' => 'IndianMatrimony'] as $slug => $name) {
            $brand = Brand::firstOrCreate(['slug' => $slug], ['name' => $name]);
            HeroBanner::firstOrCreate(['brand_id' => $brand->id, 'preset' => 'courtyard'], [
                'title' => 'Find a life partner who feels right.',
                'description' => 'Meet people who share what matters to you.',
                'position' => 10,
            ]);
            HeroBanner::firstOrCreate(['brand_id' => $brand->id, 'preset' => 'couple'], [
                'title' => 'Find matches close to home.',
                'description' => 'Meet someone in your city or a place you love.',
                'position' => 20,
            ]);
        }
    }
}
