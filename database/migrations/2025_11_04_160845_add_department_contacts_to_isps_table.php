<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('isps', function (Blueprint $table) {
            // Add general contact fields
            $table->string('contact_email')->nullable()->after('notes');
            $table->string('contact_phone')->nullable()->after('contact_email');

            // Add department-specific contact fields
            $table->string('info_email')->nullable()->after('contact_phone');
            $table->string('info_phone')->nullable()->after('info_email');
            $table->string('sales_email')->nullable()->after('info_phone');
            $table->string('sales_phone')->nullable()->after('sales_email');
            $table->string('support_email')->nullable()->after('sales_phone');
            $table->string('support_phone')->nullable()->after('support_email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('isps', function (Blueprint $table) {
            // Drop department-specific contact fields
            $table->dropColumn([
                'contact_email',
                'contact_phone',
                'info_email',
                'info_phone',
                'sales_email',
                'sales_phone',
                'support_email',
                'support_phone',
            ]);
        });
    }
};
