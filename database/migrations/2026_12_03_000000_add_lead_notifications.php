<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->string('lead_notification_channel', 20)->default('disabled');
            $table->text('notification_message')->nullable();
            $table->unsignedTinyInteger('notification_timeout_minutes')->default(10);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->string('notification_channel', 20)->default('disabled')->index();
            $table->string('notification_status', 30)->default('disabled')->index();
            $table->string('notification_message_sid')->nullable()->unique();
            $table->string('notification_error_code')->nullable();
            $table->text('notification_error')->nullable();
            $table->timestamp('notification_sent_at')->nullable();
            $table->timestamp('notification_delivered_at')->nullable();
            $table->timestamp('notification_status_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropUnique(['notification_message_sid']);
            $table->dropIndex(['notification_channel']);
            $table->dropIndex(['notification_status']);
            $table->dropColumn([
                'notification_channel', 'notification_status', 'notification_message_sid',
                'notification_error_code', 'notification_error', 'notification_sent_at',
                'notification_delivered_at', 'notification_status_updated_at',
            ]);
        });

        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['lead_notification_channel', 'notification_message', 'notification_timeout_minutes']);
        });
    }
};
