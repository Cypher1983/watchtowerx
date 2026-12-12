<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The private GitHub App WatchTowerX reads the organisation through, and the
 * switch that turns syncing on. The app's private key is stored encrypted, so
 * it needs a text column: a PEM key's ciphertext runs to several kilobytes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'github_integration')) {
                $table->boolean('github_integration')->default(false);
            }
            if (! Schema::hasColumn('configs', 'github_organisation')) {
                $table->string('github_organisation', 100)->nullable();
            }
            if (! Schema::hasColumn('configs', 'github_app_id')) {
                $table->unsignedBigInteger('github_app_id')->nullable();
            }
            if (! Schema::hasColumn('configs', 'github_installation_id')) {
                $table->unsignedBigInteger('github_installation_id')->nullable();
            }
            if (! Schema::hasColumn('configs', 'github_private_key')) {
                $table->text('github_private_key')->nullable();
            }
            if (! Schema::hasColumn('configs', 'github_private_key_uploaded_at')) {
                $table->timestamp('github_private_key_uploaded_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn([
                'github_integration',
                'github_organisation',
                'github_app_id',
                'github_installation_id',
                'github_private_key',
                'github_private_key_uploaded_at',
            ]);
        });
    }
};
