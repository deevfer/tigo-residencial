<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\LeadNotificationService;
use App\Services\TwilioSmsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TwilioStatusController extends Controller
{
    public function __invoke(Request $request, TwilioSmsService $twilio, LeadNotificationService $notifications): Response
    {
        abort_unless($twilio->hasValidSignature($request), 403);

        $lead = Lead::where('notification_message_sid', $request->input('MessageSid'))->first();

        if ($lead) {
            $notifications->updateFromTwilio($lead, $request->all());
        }

        return response('', 204);
    }
}
