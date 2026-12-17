<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a site's https response says about its security: the status, the
 * security headers it sends, headers that give away software versions, its
 * cookies' flags, and whether plain http redirects to https.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_security_scans', function (Blueprint $table) {
            $table->unsignedSmallInteger('http_status')->nullable()->after('legacy_protocols');
            $table->json('security_headers')->nullable()->after('http_status');
            $table->json('version_leaks')->nullable()->after('security_headers');
            $table->json('cookies')->nullable()->after('version_leaks');
            $table->boolean('https_redirect')->nullable()->after('cookies');
            $table->string('headers_error', 255)->nullable()->after('https_redirect');
        });
    }

    public function down(): void
    {
        Schema::table('site_security_scans', function (Blueprint $table) {
            $table->dropColumn(['http_status', 'security_headers', 'version_leaks', 'cookies', 'https_redirect', 'headers_error']);
        });
    }
};
