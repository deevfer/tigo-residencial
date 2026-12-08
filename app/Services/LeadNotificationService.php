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
            if ($channel === 'lookup') {
                $this->processLookup($lead, $settings);

                return;
            }

            throw new \RuntimeException('WhatsApp aun no tiene credenciales de Meta configuradas.');
        } catch (Throwable $exception) {
            $lead->update([
                'notification_status' => $channel === 'lookup' ? 'lookup_error' : 'failed',
                'notification_error' => str($exception->getMessage())->limit(2000)->toString(),
                'notification_status_updated_at' => now(),
                'lookup_checked_at' => $channel === 'lookup' ? now() : null,
                'zapier_status' => 'disabled',
            ]);
        }
    }

    private function processLookup(Lead $lead, SiteSetting $settings): void
    {
        $result = app(TwilioLookupService::class)->check($lead);
        $status = $this->lookupStatus($result);
        $accepted = in_array($status, ['active', 'line_confirmed'], true);

        $lead->update([
            'notification_status' => $status,
            'lookup_valid' => $result['valid'],
            'lookup_line_type' => $result['line_type'],
            'lookup_carrier' => $result['carrier'],
            'lookup_checked_at' => now(),
            'notification_error_code' => $result['line_status_error'] ?: $result['line_type_error'],
            'notification_error' => $this->lookupDetail($status, $result),
            'notification_status_updated_at' => now(),
            'zapier_status' => $accepted ? 'pending' : 'disabled',
        ]);

        if ($accepted) {
            app(ZapierLeadWebhook::class)->send($lead->fresh(), $settings);
        }
    }

    private function lookupStatus(array $result): string
    {
        if (! $result['valid']) {
            return 'invalid';
        }

        if (filled($result['line_type']) && ! in_array($result['line_type'], ['mobile', 'landline'], true)) {
            return 'unsupported_line_type';
        }

        if (
            $result['line_status'] === 'unknown'
            && $result['line_status_error'] === 60600
            && in_array($result['line_type'], ['mobile', 'landline'], true)
            && filled($result['carrier'])
        ) {
            return 'line_confirmed';
        }

        return in_array($result['line_status'], ['active', 'reachable', 'unreachable', 'inactive'], true)
            ? $result['line_status']
            : 'unknown';
    }

    private function lookupDetail(string $status, array $result): ?string
    {
        return match ($status) {
            'invalid' => 'Twilio determino que el numero no es valido: '.implode(', ', $result['validation_errors'] ?: ['sin detalle']),
            'unsupported_line_type' => 'El numero corresponde a una linea no admitida: '.$result['line_type'].'.',
            'inactive' => 'El numero no esta asignado a un suscriptor activo.',
            'unreachable' => 'Numero activo, pero el dispositivo esta apagado o fuera de cobertura temporalmente.',
            'line_confirmed' => 'Numero valido con operador y tipo de linea identificado. Twilio no pudo consultar el estado de red por cobertura limitada (60600).',
            'unknown' => 'Twilio no pudo confirmar el estado de la linea. El lead requiere revision manual.',
            default => null,
        };
    }
}
