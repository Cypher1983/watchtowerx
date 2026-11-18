<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * toggleActive() forced status = 'Up' without touching is_online, leaving
 * systems (all inactive on prod: 6, 7, 8, 10, 16, 33, 34) showing 'Up' on
 * pages that read status and 'Offline' on pages that read is_online. is_online
 * is written by the monitors themselves, so status follows it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('monitored_systems')->where('is_online', true)->where('status', '!=', 'Up')->update(['status' => 'Up']);
        DB::table('monitored_systems')->where('is_online', false)->where('status', '!=', 'Down')->update(['status' => 'Down']);
    }

    public function down(): void
    {
        // Irreversible: the previous mismatched values carried no information.
    }
};
