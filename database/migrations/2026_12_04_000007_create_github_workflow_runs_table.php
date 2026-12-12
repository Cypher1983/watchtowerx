<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workflow runs on each repository's default branch. Runs on other branches
 * are not stored; stored runs are kept, never pruned.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('github_workflow_runs')) {
            Schema::create('github_workflow_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('github_repository_id')->constrained('github_repositories')->restrictOnDelete();
                $table->unsignedBigInteger('run_id')->unique();
                $table->string('workflow_name');
                $table->unsignedInteger('run_number');
                $table->string('display_title')->nullable();
                $table->string('head_branch');
                $table->char('head_sha', 40);
                $table->string('event', 50);
                $table->string('status', 30);
                $table->string('conclusion', 30)->nullable();
                $table->string('html_url');
                $table->timestamp('run_started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['github_repository_id', 'run_started_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('github_workflow_runs');
    }
};
