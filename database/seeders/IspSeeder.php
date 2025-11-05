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
                'name' => 'Afrihost',
                'code' => 'AFRIHOST',
                'country_id' => 8, // South Africa
                'website' => 'https://www.afrihost.com',
                'info_email' => 'info@afrihost.com',
                'sales_email' => 'sales@afrihost.com',
                'support_email' => 'support@afrihost.com',
                'notes' => 'Major South African ISP and hosting provider',
                'is_active' => true,
            ],
            [
                'name' => 'TechnoDezi',
                'code' => 'TECHNO',
                'country_id' => 8, // South Africa
                'website' => 'https://www.technodezi.co.za',
                'info_email' => 'info@technodezi.co.za',
                'sales_email' => 'sales@technodezi.co.za',
                'support_email' => 'support@technodezi.co.za',
                'notes' => 'South African web hosting and domain registration company',
                'is_active' => true,
            ],
            [
                'name' => 'Nymbis',
                'code' => 'NYMBIS',
                'country_id' => 8, // South Africa
                'website' => 'https://www.nymbis.co.za',
                'info_email' => 'info@nymbis.co.za',
                'sales_email' => 'sales@nymbis.co.za',
                'support_email' => 'support@nymbis.co.za',
                'notes' => 'South African web hosting provider',
                'is_active' => true,
            ],
            [
                'name' => 'Amazon Web Services (AWS)',
                'code' => 'AWS',
                'country_id' => 1, // USA (AWS is global but headquartered in USA)
                'website' => 'https://aws.amazon.com',
                'info_email' => 'aws@amazon.com',
                'sales_email' => 'aws@amazon.com',
                'support_email' => 'support@aws.amazon.com',
                'notes' => 'Global cloud computing platform',
                'is_active' => true,
            ],
            [
                'name' => 'Hetzner',
                'code' => 'HETZNER',
                'country_id' => 6, // Germany
                'website' => 'https://www.hetzner.com',
                'info_email' => 'info@hetzner.com',
                'sales_email' => 'sales@hetzner.com',
                'support_email' => 'support@hetzner.com',
                'notes' => 'European hosting provider with South African presence',
                'is_active' => true,
            ],
            [
                'name' => 'xneelo (formerly Hetzner SA)',
                'code' => 'XNEEL0',
                'country_id' => 8, // South Africa
                'website' => 'https://xneelo.co.za',
                'info_email' => 'info@xneelo.co.za',
                'sales_email' => 'sales@xneelo.co.za',
                'support_email' => 'support@xneelo.co.za',
                'notes' => 'South African division of Hetzner',
                'is_active' => true,
            ],
            [
                'name' => 'Host Africa',
                'code' => 'HOSTAFRICA',
                'country_id' => 8, // South Africa
                'website' => 'https://www.hostafrica.com',
                'info_email' => 'info@hostafrica.com',
                'sales_email' => 'sales@hostafrica.com',
                'support_email' => 'support@hostafrica.com',
                'notes' => 'South African web hosting and domain provider',
                'is_active' => true,
            ],
            [
                'name' => 'Web Africa',
                'code' => 'WEBAFRICA',
                'country_id' => 8, // South Africa
                'website' => 'https://www.webafrica.co.za',
                'info_email' => 'info@webafrica.co.za',
                'sales_email' => 'sales@webafrica.co.za',
                'support_email' => 'support@webafrica.co.za',
                'notes' => 'South African internet service provider',
                'is_active' => true,
            ],
            [
                'name' => 'Wix',
                'code' => 'WIX',
                'country_id' => 1, // USA (Wix is Israeli-American company)
                'website' => 'https://www.wix.com',
                'info_email' => 'info@wix.com',
                'sales_email' => 'sales@wix.com',
                'support_email' => 'support@wix.com',
                'notes' => 'Website builder and hosting platform',
                'is_active' => true,
            ],
        ];

        foreach ($isps as $isp) {
            Isp::create($isp);
        }
    }
}
