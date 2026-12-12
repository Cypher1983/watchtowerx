<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release lines of the software BeaconX reports (PHP 8.4, Laravel 12, BeaconX 9…):
 * the newest version in each line and when its support ends. Refreshed in place
 * by releases:sync, so a reported version can be rated against its line.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_releases')) {
            Schema::create('product_releases', function (Blueprint $table) {
                $table->id();
                $table->string('product', 30);
                $table->string('cycle', 30);
                $table->string('latest', 50)->nullable();
                // Bug fixes end; security fixes may continue until eol_on.
                $table->date('support_ends_on')->nullable();
                $table->date('eol_on')->nullable();
                // Some lines are past end of life with no date given.
                $table->boolean('eol_reached')->default(false);
                // DATETIME: on prod (MariaDB) a first NOT NULL TIMESTAMP would reset on every update.
                $table->dateTime('fetched_at');
                $table->timestamps();

                $table->unique(['product', 'cycle']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_releases');
    }
};
