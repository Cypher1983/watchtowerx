<?php

namespace Database\Seeders;

use App\Models\Isp;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class IspSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $isps = [
            [
                'name' => 'Vodacom',
                'code' => 'VOD',
                'country' => 'South Africa',
                'website' => 'https://www.vodacom.co.za',
                'contact_email' => 'support@vodacom.co.za',
                'contact_phone' => '+27 82 135',
                'notes' => 'Major telecommunications provider in South Africa',
                'is_active' => true,
            ],
            [
                'name' => 'MTN',
                'code' => 'MTN',
                'country' => 'South Africa',
                'website' => 'https://www.mtn.co.za',
                'contact_email' => 'support@mtn.co.za',
                'contact_phone' => '083 1000',
                'notes' => 'Leading mobile network operator in South Africa',
                'is_active' => true,
            ],
            [
                'name' => 'Telkom',
                'code' => 'TEL',
                'country' => 'South Africa',
                'website' => 'https://www.telkom.co.za',
                'contact_email' => 'support@telkom.co.za',
                'contact_phone' => '0800 124 000',
                'notes' => 'Fixed-line and mobile telecommunications provider',
                'is_active' => true,
            ],
            [
                'name' => 'Comcast',
                'code' => 'COM',
                'country' => 'United States',
                'website' => 'https://www.comcast.com',
                'contact_email' => 'support@comcast.com',
                'contact_phone' => '1-800-COMCAST',
                'notes' => 'Major cable and internet provider in the US',
                'is_active' => true,
            ],
            [
                'name' => 'Verizon',
                'code' => 'VER',
                'country' => 'United States',
                'website' => 'https://www.verizon.com',
                'contact_email' => 'support@verizon.com',
                'contact_phone' => '1-800-VERIZON',
                'notes' => 'Leading telecommunications company in the US',
                'is_active' => true,
            ],
            [
                'name' => 'British Telecom',
                'code' => 'BT',
                'country' => 'United Kingdom',
                'website' => 'https://www.bt.com',
                'contact_email' => 'support@bt.com',
                'contact_phone' => '0800 800 150',
                'notes' => 'Major telecommunications provider in the UK',
                'is_active' => true,
            ],
            [
                'name' => 'Vodafone UK',
                'code' => 'VODUK',
                'country' => 'United Kingdom',
                'website' => 'https://www.vodafone.co.uk',
                'contact_email' => 'support@vodafone.co.uk',
                'contact_phone' => '191',
                'notes' => 'Mobile network operator in the UK',
                'is_active' => true,
            ],
        ];

        foreach ($isps as $isp) {
            Isp::create($isp);
        }
    }
}
