<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sites an ISP outage email is about, each with the outage it covers: one
 * row for a single site's email, one per site for an email listing several
 * sites of one ISP (a server's combined alert). A site is emailed once per
 * outage, whichever email covered it. History like isp_notifications: no ON
 * DELETE, as sites are soft-deleted. The emails recorded so far each cover
 * their own site, so they are copied in.
 */
return new class extends Migration
{
    private const BACKFILL_CHUNK = 500;

    public function up(): void
    {
        if (Schema::hasTable('isp_notification_sites')) {
            return;
        }

        Schema::create('isp_notification_sites', function (Blueprint $table) {
            $table->foreignId('isp_notification_id')->constrained('isp_notifications');
            $table->foreignId('monitored_system_id')->constrained('monitored_systems');
            $table->dateTime('outage_started_at')->nullable();

            $table->primary(['isp_notification_id', 'monitored_system_id']);
            $table->index(['monitored_system_id', 'outage_started_at'], 'isp_notification_sites_system_outage_index');
        });

        DB::table('isp_notifications')
            ->whereNotNull('monitored_system_id')
            ->select(['id', 'monitored_system_id', 'outage_started_at'])
            ->orderBy('id')
            ->chunk(self::BACKFILL_CHUNK, function ($rows): void {
                DB::table('isp_notification_sites')->insertOrIgnore($rows->map(fn ($row) => [
                    'isp_notification_id' => $row->id,
                    'monitored_system_id' => $row->monitored_system_id,
                    'outage_started_at' => $row->outage_started_at,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('isp_notification_sites');
    }
};
