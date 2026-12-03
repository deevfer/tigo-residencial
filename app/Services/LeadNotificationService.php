<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\SiteSetting;
use Throwable;

class LeadNotificationService
{
    public function start(Lead $lead, SiteSetting $settings): void
    {
        $channel = $settings->leadNotificationChannel();

        $lead->update([
            'notification_channel' => $channel,
            'notification_status' => $channel === 'disabled' ? 'disabled' : 'pending',
            'zapier_status' => $channel === 'disabled' ? $lead->zapier_status : 'pending',
        ]);

        if ($channel === 'disabled') {
            app(ZapierLeadWebhook::class)->send($lead, $settings);
            return;
        }

        try {
            if ($channel === 'sms') {
                app(TwilioSmsService::class)->send($lead, $settings);
                return;
            }

            throw new \RuntimeException('WhatsApp aun no tiene credenciales de Meta configuradas.');
        } catch (Throwable $exception) {
            $lead->update([
                'notification_status' => 'failed',
                'notification_error' => str($exception->getMessage())->limit(2000)->toString(),
                'notification_status_updated_at' => now(),
                'zapier_status' => 'disabled',
            ]);
        }
    }

    public function updateFromTwilio(Lead $lead, array $payload): void
    {
        $status = (string) ($payload['MessageStatus'] ?? 'unknown');
        $updates = [
            'notification_status' => $status,
            'notification_error_code' => $payload['ErrorCode'] ?? null,
            'notification_error' => $payload['ErrorMessage'] ?? null,
            'notification_status_updated_at' => now(),
        ];

        if ($status === 'delivered') {
            $updates['notification_delivered_at'] = now();
        }

        if (in_array($status, ['failed', 'undelivered', 'canceled'], true)) {
            $updates['zapier_status'] = 'disabled';
        }

        $lead->update($updates);

        if ($status === 'delivered' && $lead->zapier_status !== 'sent') {
            app(ZapierLeadWebhook::class)->send($lead->fresh(), SiteSetting::current());
        }
    }

    public function expirePending(): int
    {
        $settings = SiteSetting::current();
        $deadline = now()->subMinutes(max(5, min(10, $settings->notification_timeout_minutes ?: 10)));

        return Lead::query()
            ->whereIn('notification_status', ['pending', 'queued', 'accepted', 'sending', 'sent'])
            ->where('notification_sent_at', '<=', $deadline)
            ->update([
                'notification_status' => 'no_confirmation',
                'notification_error' => 'No se recibio confirmacion de entrega dentro del tiempo configurado.',
                'notification_status_updated_at' => now(),
                'zapier_status' => 'disabled',
            ]);
    }

    public function syncPending(): int
    {
        $count = 0;

        Lead::query()
            ->where('notification_channel', 'sms')
            ->whereIn('notification_status', ['pending', 'queued', 'accepted', 'sending', 'sent'])
            ->whereNotNull('notification_message_sid')
            ->eachById(function (Lead $lead) use (&$count): void {
                try {
                    $payload = app(TwilioSmsService::class)->status($lead->notification_message_sid);
                    $this->updateFromTwilio($lead, $payload);
                    $count++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return $count;
    }
}
