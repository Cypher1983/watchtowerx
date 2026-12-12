<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Open security alert counts per repository, tool and day. Today's row is
 * refreshed hourly; earlier days are kept as they ended, so trends can be
 * charted later. Counts only: alert details stay in GitHub.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('github_alert_snapshots')) {
            Schema::create('github_alert_snapshots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('github_repository_id')->constrained('github_repositories')->restrictOnDelete();
                $table->date('captured_on');
                $table->string('tool', 20);
                $table->unsignedInteger('critical')->default(0);
                $table->unsignedInteger('high')->default(0);
                $table->unsignedInteger('medium')->default(0);
                $table->unsignedInteger('low')->default(0);
                $table->timestamps();

                $table->unique(['github_repository_id', 'tool', 'captured_on'], 'github_alert_snapshots_repo_tool_day_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('github_alert_snapshots');
    }
};
