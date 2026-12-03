<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TwilioSmsService
{
    public function send(Lead $lead, SiteSetting $settings): void
    {
        $sid = config('services.twilio.account_sid');
        $token = config('services.twilio.auth_token');
        $from = config('services.twilio.from');
        $messagingServiceSid = config('services.twilio.messaging_service_sid');

        if (blank($sid) || blank($token) || (blank($from) && blank($messagingServiceSid))) {
            throw new RuntimeException('La configuracion de Twilio esta incompleta.');
        }

        $payload = [
            'To' => '+502'.$lead->phone,
            'Body' => config('services.twilio.trial_template')
                ?: ($settings->notification_message ?: 'Hemos recibido tus datos. En unos minutos un asesor de ventas se estará contactando contigo del número 2301-2302 para brindarte más información.'),
            'StatusCallback' => route('twilio.status'),
        ];

        $payload[filled($messagingServiceSid) ? 'MessagingServiceSid' : 'From'] = $messagingServiceSid ?: $from;

        $response = Http::asForm()
            ->withBasicAuth($sid, $token)
            ->timeout(15)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", $payload);

        if (! $response->successful() || blank($response->json('sid'))) {
            throw new RuntimeException((string) ($response->json('message') ?: 'Twilio no acepto el mensaje.'));
        }

        $lead->update([
            'notification_status' => $response->json('status') ?: 'queued',
            'notification_message_sid' => $response->json('sid'),
            'notification_sent_at' => now(),
            'notification_status_updated_at' => now(),
        ]);
    }

    public function hasValidSignature(Request $request): bool
    {
        $token = (string) config('services.twilio.auth_token');
        $signature = (string) $request->header('X-Twilio-Signature');

        if ($token === '' || $signature === '') {
            return false;
        }

        $data = $request->fullUrl();
        $parameters = $request->all();
        ksort($parameters, SORT_STRING);

        foreach ($parameters as $key => $value) {
            $data .= $key.(is_array($value) ? implode('', $value) : $value);
        }

        return hash_equals($signature, base64_encode(hash_hmac('sha1', $data, $token, true)));
    }

    public function status(string $messageSid): array
    {
        $sid = config('services.twilio.account_sid');
        $token = config('services.twilio.auth_token');

        if (blank($sid) || blank($token)) {
            throw new RuntimeException('La configuracion de Twilio esta incompleta.');
        }

        $response = Http::withBasicAuth($sid, $token)
            ->timeout(15)
            ->get("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages/{$messageSid}.json");

        if (! $response->successful()) {
            throw new RuntimeException((string) ($response->json('message') ?: 'No se pudo consultar el estado en Twilio.'));
        }

        return [
            'MessageStatus' => $response->json('status') ?: 'unknown',
            'ErrorCode' => $response->json('error_code'),
            'ErrorMessage' => $response->json('error_message'),
        ];
    }
}
