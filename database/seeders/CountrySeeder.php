<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Country;

class CountrySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $countries = [
            [
                'name' => 'United States',
                'code' => 'US',
                'code_alpha3' => 'USA',
                'phone_code' => '+1',
                'currency_code' => 'USD',
                'currency_symbol' => '$',
                'flag' => '🇺🇸',
                'is_active' => true,
            ],
            [
                'name' => 'United Kingdom',
                'code' => 'GB',
                'code_alpha3' => 'GBR',
                'phone_code' => '+44',
                'currency_code' => 'GBP',
                'currency_symbol' => '£',
                'flag' => '🇬🇧',
                'is_active' => true,
            ],
            [
                'name' => 'Canada',
                'code' => 'CA',
                'code_alpha3' => 'CAN',
                'phone_code' => '+1',
                'currency_code' => 'CAD',
                'currency_symbol' => 'C$',
                'flag' => '🇨🇦',
                'is_active' => true,
            ],
            [
                'name' => 'Australia',
                'code' => 'AU',
                'code_alpha3' => 'AUS',
                'phone_code' => '+61',
                'currency_code' => 'AUD',
                'currency_symbol' => 'A$',
                'flag' => '🇦🇺',
                'is_active' => true,
            ],
            [
                'name' => 'Germany',
                'code' => 'DE',
                'code_alpha3' => 'DEU',
                'phone_code' => '+49',
                'currency_code' => 'EUR',
                'currency_symbol' => '€',
                'flag' => '🇩🇪',
                'is_active' => true,
            ],
            [
                'name' => 'France',
                'code' => 'FR',
                'code_alpha3' => 'FRA',
                'phone_code' => '+33',
                'currency_code' => 'EUR',
                'currency_symbol' => '€',
                'flag' => '🇫🇷',
                'is_active' => true,
            ],
            [
                'name' => 'Japan',
                'code' => 'JP',
                'code_alpha3' => 'JPN',
                'phone_code' => '+81',
                'currency_code' => 'JPY',
                'currency_symbol' => '¥',
                'flag' => '🇯🇵',
                'is_active' => true,
            ],
            [
                'name' => 'South Africa',
                'code' => 'ZA',
                'code_alpha3' => 'ZAF',
                'phone_code' => '+27',
                'currency_code' => 'ZAR',
                'currency_symbol' => 'R',
                'flag' => '🇿🇦',
                'is_active' => true,
            ],
        ];

        foreach ($countries as $country) {
            Country::create($country);
        }
    }
}
