<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The GitHub repository a monitored system is built from, so its deploys and
 * build status can sit beside its outages. Optional; no cascade either way:
 * repositories are only ever soft-deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'github_repository_id')) {
                $table->foreignId('github_repository_id')
                    ->nullable()
                    ->after('resolv_application_slug')
                    ->constrained('github_repositories')
                    ->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropConstrainedForeignId('github_repository_id');
        });
    }
};
