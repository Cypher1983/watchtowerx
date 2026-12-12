<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Resolv application a monitored system belongs to. Not unique: a site
 * and its server can share one application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'resolv_application_slug')) {
                $table->string('resolv_application_slug', 100)->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropIndex(['resolv_application_slug']);
            $table->dropColumn('resolv_application_slug');
        });
    }
};
