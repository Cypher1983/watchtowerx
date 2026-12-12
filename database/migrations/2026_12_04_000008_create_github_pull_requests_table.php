<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pull requests per repository. A closed or merged pull request keeps its row
 * with the date it closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('github_pull_requests')) {
            Schema::create('github_pull_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('github_repository_id')->constrained('github_repositories')->restrictOnDelete();
                $table->unsignedBigInteger('github_id')->unique();
                $table->unsignedInteger('number');
                $table->string('title');
                $table->string('author')->nullable();
                $table->string('html_url');
                $table->boolean('draft')->default(false);
                $table->string('review_state', 30)->nullable();
                $table->timestamp('opened_at');
                $table->timestamp('github_updated_at');
                $table->timestamp('closed_at')->nullable();
                $table->timestamp('merged_at')->nullable();
                $table->timestamps();

                $table->index(['github_repository_id', 'closed_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('github_pull_requests');
    }
};
