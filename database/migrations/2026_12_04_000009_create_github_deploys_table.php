<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deploys per repository, from whichever signal the repository ships by:
 * GitHub deployments, releases, or merges to the default branch. Each repository
 * chooses its signal; "auto" uses deployments when it has any, else merges.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('github_repositories', function (Blueprint $table) {
            if (! Schema::hasColumn('github_repositories', 'deploy_signal')) {
                $table->string('deploy_signal', 20)->default('auto')->after('pushed_at');
            }
        });

        if (! Schema::hasTable('github_deploys')) {
            Schema::create('github_deploys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('github_repository_id')->constrained('github_repositories')->restrictOnDelete();
                $table->string('source', 20);
                $table->string('source_id', 64);
                $table->string('name')->nullable();
                $table->string('ref')->nullable();
                $table->char('sha', 40)->nullable();
                $table->string('environment')->nullable();
                $table->string('html_url')->nullable();
                $table->timestamp('deployed_at');
                $table->timestamps();

                $table->unique(['github_repository_id', 'source', 'source_id']);
                $table->index(['github_repository_id', 'deployed_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('github_deploys');

        Schema::table('github_repositories', function (Blueprint $table) {
            $table->dropColumn('deploy_signal');
        });
    }
};
