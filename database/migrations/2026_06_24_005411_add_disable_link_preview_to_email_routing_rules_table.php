<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('email_routing_rules', function (Blueprint $table) {
            if (!Schema::hasColumn('email_routing_rules', 'disable_link_preview')) {
                $table->boolean('disable_link_preview')->default(false)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('email_routing_rules', function (Blueprint $table) {
            $table->dropColumn('disable_link_preview');
        });
    }
};
