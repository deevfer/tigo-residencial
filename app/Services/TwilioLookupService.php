<?php

namespace App\Services;

use App\Models\Lead;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TwilioLookupService
{
    public function check(Lead $lead): array
    {
        $sid = config('services.twilio.account_sid');
        $token = config('services.twilio.auth_token');

        if (blank($sid) || blank($token)) {
            throw new RuntimeException('La configuracion de Twilio Lookup esta incompleta.');
        }

        $phone = rawurlencode('+502'.$lead->phone);
        $response = Http::withBasicAuth($sid, $token)
            ->timeout(15)
            ->get("https://lookups.twilio.com/v2/PhoneNumbers/{$phone}", [
                'Fields' => 'line_type_intelligence,line_status',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException((string) ($response->json('message') ?: 'No se pudo validar el numero con Twilio Lookup.'));
        }

        return [
            'valid' => (bool) $response->json('valid', false),
            'validation_errors' => $response->json('validation_errors', []),
            'line_type' => $response->json('line_type_intelligence.type'),
            'carrier' => $response->json('line_type_intelligence.carrier_name'),
            'line_type_error' => $response->json('line_type_intelligence.error_code'),
            'line_status' => strtolower((string) ($response->json('line_status.status') ?: 'unknown')),
            'line_status_error' => $response->json('line_status.error_code'),
        ];
    }
}
