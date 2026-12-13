<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\District;
use App\Models\Language;
use App\Models\State;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $india = Country::query()->updateOrCreate(
            ['iso_code' => 'IN'],
            ['name' => 'India', 'is_active' => true],
        );

        $states = [
            'MH' => ['Maharashtra', ['Mumbai' => 'Mumbai', 'Pune' => 'Pune']],
            'DL' => ['Delhi', ['Delhi' => 'New Delhi']],
            'KA' => ['Karnataka', ['Bengaluru' => 'Bengaluru']],
            'TN' => ['Tamil Nadu', ['Chennai' => 'Chennai']],
            'UP' => ['Uttar Pradesh', ['Lucknow' => 'Lucknow']],
            'WB' => ['West Bengal', ['Kolkata' => 'Kolkata']],
        ];

        foreach ($states as $code => [$stateName, $cities]) {
            $state = State::query()->updateOrCreate(
                ['country_id' => $india->id, 'code' => $code],
                ['name' => $stateName, 'is_active' => true],
            );

            foreach ($cities as $districtName => $cityName) {
                $district = District::query()->updateOrCreate(
                    ['state_id' => $state->id, 'code' => $districtName],
                    ['name' => $districtName, 'is_active' => true],
                );

                City::query()->updateOrCreate(
                    ['district_id' => $district->id, 'name' => $cityName],
                    ['state_id' => $state->id, 'is_active' => true],
                );
            }
        }

        foreach (['en' => 'English', 'hi' => 'Hindi'] as $code => $name) {
            Language::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_active' => true],
            );
        }
    }
}
