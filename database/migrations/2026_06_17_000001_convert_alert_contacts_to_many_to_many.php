<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('alert_contact_monitored_system')) {
            Schema::create('alert_contact_monitored_system', function (Blueprint $table) {
                $table->foreignId('alert_contact_id')->constrained('alert_contacts')->cascadeOnDelete();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->cascadeOnDelete();
                $table->primary(['alert_contact_id', 'monitored_system_id']);
            });
        }

        // Migrate existing site-specific rows to the pivot table (only when column still exists)
        if (Schema::hasColumn('alert_contacts', 'monitored_system_id')) {
            DB::table('alert_contacts')
                ->whereNotNull('monitored_system_id')
                ->orderBy('id')
                ->each(function ($contact) {
                    DB::table('alert_contact_monitored_system')->insertOrIgnore([
                        'alert_contact_id'    => $contact->id,
                        'monitored_system_id' => $contact->monitored_system_id,
                    ]);
                });
        }

        if (Schema::hasColumn('alert_contacts', 'monitored_system_id')) {
            // MySQL requires the FK to be dropped before the composite index that covers it
            Schema::table('alert_contacts', function (Blueprint $table) {
                $table->dropForeign(['monitored_system_id']);
            });

            Schema::table('alert_contacts', function (Blueprint $table) {
                $table->dropIndex(['monitored_system_id', 'is_active']);
                $table->dropColumn('monitored_system_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('alert_contacts', function (Blueprint $table) {
            $table->foreignId('monitored_system_id')
                ->nullable()
                ->constrained('monitored_systems')
                ->cascadeOnDelete();
            $table->index(['monitored_system_id', 'is_active']);
        });

        // Restore single-site contacts from pivot (best-effort: picks first site per contact)
        DB::table('alert_contact_monitored_system')
            ->orderBy('alert_contact_id')
            ->each(function ($pivot) {
                DB::table('alert_contacts')
                    ->where('id', $pivot->alert_contact_id)
                    ->whereNull('monitored_system_id')
                    ->update(['monitored_system_id' => $pivot->monitored_system_id]);
            });

        Schema::dropIfExists('alert_contact_monitored_system');
    }
};
