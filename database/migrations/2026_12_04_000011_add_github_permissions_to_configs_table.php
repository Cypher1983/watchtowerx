<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The permissions the GitHub App's installation grants, as GitHub last reported
 * them. Settings lists them, the sync skips what the app can't read, and pages
 * hide what was never synced.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'github_permissions')) {
                $table->json('github_permissions')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('github_permissions');
        });
    }
};
