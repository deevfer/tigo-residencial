<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->boolean('lookup_valid')->nullable()->after('notification_status');
            $table->string('lookup_line_type', 40)->nullable()->after('lookup_valid');
            $table->string('lookup_carrier')->nullable()->after('lookup_line_type');
            $table->timestamp('lookup_checked_at')->nullable()->after('lookup_carrier');
        });

        DB::table('site_settings')->whereIn('lead_notification_channel', ['disabled', 'sms'])->update([
            'lead_notification_channel' => 'lookup',
        ]);
    }

    public function down(): void
    {
        DB::table('site_settings')->where('lead_notification_channel', 'lookup')->update([
            'lead_notification_channel' => 'disabled',
        ]);

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['lookup_valid', 'lookup_line_type', 'lookup_carrier', 'lookup_checked_at']);
        });
    }
};
