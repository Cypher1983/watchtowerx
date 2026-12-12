<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who a deploy or workflow run came from: a GitHub login, or a commit's
 * author name when the commit is not linked to a GitHub account. Rows synced
 * before this keep null until GitHub lists them again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('github_deploys', function (Blueprint $table) {
            if (! Schema::hasColumn('github_deploys', 'actor')) {
                $table->string('actor')->nullable()->after('environment');
            }
        });

        Schema::table('github_workflow_runs', function (Blueprint $table) {
            if (! Schema::hasColumn('github_workflow_runs', 'actor')) {
                $table->string('actor')->nullable()->after('event');
            }
        });
    }

    public function down(): void
    {
        Schema::table('github_deploys', function (Blueprint $table) {
            $table->dropColumn('actor');
        });

        Schema::table('github_workflow_runs', function (Blueprint $table) {
            $table->dropColumn('actor');
        });
    }
};
