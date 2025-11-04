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
        $isps = [];

        foreach ($isps as $isp) {
            Isp::create($isp);
        }
    }
}
