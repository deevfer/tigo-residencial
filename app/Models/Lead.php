<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $fillable = [
        'name',
        'phone',
        'contact_preference',
        'source',
        'ip_address',
        'user_agent',
        'zapier_status',
        'zapier_sent_at',
        'zapier_response_code',
        'zapier_response_body',
        'zapier_error',
        'notification_channel',
        'notification_status',
        'lookup_valid',
        'lookup_line_type',
        'lookup_carrier',
        'lookup_checked_at',
        'notification_message_sid',
        'notification_error_code',
        'notification_error',
        'notification_sent_at',
        'notification_delivered_at',
        'notification_status_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'zapier_sent_at' => 'datetime',
            'notification_sent_at' => 'datetime',
            'notification_delivered_at' => 'datetime',
            'notification_status_updated_at' => 'datetime',
            'lookup_valid' => 'boolean',
            'lookup_checked_at' => 'datetime',
        ];
    }
}
