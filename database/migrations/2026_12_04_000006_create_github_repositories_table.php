<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per repository the GitHub App can see. A repository that disappears
 * from GitHub is soft-deleted, never removed, so its runs, deploys and pull
 * requests keep their history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('github_repositories')) {
            Schema::create('github_repositories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('github_id')->unique();
                $table->string('name');
                $table->string('full_name')->index();
                $table->string('html_url');
                $table->string('visibility', 20);
                $table->string('default_branch');
                $table->boolean('archived')->default(false);
                $table->timestamp('pushed_at')->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('github_repositories');
    }
};
