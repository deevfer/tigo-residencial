<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\SiteSetting;
use App\Services\LeadNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadNotificationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.twilio.account_sid', 'AC_test');
        config()->set('services.twilio.auth_token', 'token_test');
        config()->set('services.twilio.from', '+17372212163');
        config()->set('app.url', 'https://example.test');
    }

    public function test_sms_delivery_is_required_before_sending_to_zapier(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SM123', 'status' => 'queued'], 201),
            'hooks.zapier.test/*' => Http::response(['ok' => true], 200),
        ]);

        $settings = SiteSetting::current();
        $settings->update([
            'lead_notification_channel' => 'sms',
            'zapier_enabled' => true,
            'zapier_webhook_url' => 'https://hooks.zapier.test/lead',
        ]);
        $lead = Lead::create($this->leadData());

        app(LeadNotificationService::class)->start($lead, $settings);

        $lead->refresh();
        $this->assertSame('queued', $lead->notification_status);
        $this->assertSame('pending', $lead->zapier_status);
        Http::assertSentCount(1);

        app(LeadNotificationService::class)->updateFromTwilio($lead, [
            'MessageStatus' => 'delivered',
        ]);

        $lead->refresh();
        $this->assertSame('delivered', $lead->notification_status);
        $this->assertSame('sent', $lead->zapier_status);
        $this->assertNotNull($lead->notification_delivered_at);
        Http::assertSentCount(2);
    }

    public function test_failed_sms_stays_in_cms_and_is_not_sent_to_zapier(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response(['message' => 'Invalid destination'], 400),
            'hooks.zapier.test/*' => Http::response(['ok' => true], 200),
        ]);

        $settings = SiteSetting::current();
        $settings->update([
            'lead_notification_channel' => 'sms',
            'zapier_enabled' => true,
            'zapier_webhook_url' => 'https://hooks.zapier.test/lead',
        ]);
        $lead = Lead::create($this->leadData());

        app(LeadNotificationService::class)->start($lead, $settings);

        $lead->refresh();
        $this->assertSame('failed', $lead->notification_status);
        $this->assertSame('disabled', $lead->zapier_status);
        Http::assertSentCount(1);
    }

    public function test_trial_mode_uses_a_twilio_predefined_template(): void
    {
        config()->set('services.twilio.trial_template', 'sms_customer_support');
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SMtrial', 'status' => 'queued'], 201)]);
        $settings = SiteSetting::current();
        $settings->update(['lead_notification_channel' => 'sms']);

        app(LeadNotificationService::class)->start(Lead::create($this->leadData()), $settings);

        Http::assertSent(fn ($request) => $request['Body'] === 'sms_customer_support');
    }

    public function test_pending_sms_can_be_synchronized_without_a_callback(): void
    {
        Http::fake(['api.twilio.com/*' => Http::response([
            'status' => 'delivered',
            'error_code' => null,
            'error_message' => null,
        ], 200)]);
        $lead = Lead::create(array_merge($this->leadData(), [
            'notification_channel' => 'sms',
            'notification_status' => 'sent',
            'notification_message_sid' => 'SMsync',
            'notification_sent_at' => now(),
        ]));

        $this->assertSame(1, app(LeadNotificationService::class)->syncPending());
        $this->assertSame('delivered', $lead->fresh()->notification_status);
    }

    public function test_unconfirmed_sms_expires_without_zapier_delivery(): void
    {
        $settings = SiteSetting::current();
        $settings->update(['notification_timeout_minutes' => 10]);
        $lead = Lead::create(array_merge($this->leadData(), [
            'notification_channel' => 'sms',
            'notification_status' => 'sent',
            'notification_sent_at' => now()->subMinutes(11),
            'zapier_status' => 'pending',
        ]));

        $this->assertSame(1, app(LeadNotificationService::class)->expirePending());

        $lead->refresh();
        $this->assertSame('no_confirmation', $lead->notification_status);
        $this->assertSame('disabled', $lead->zapier_status);
    }

    private function leadData(): array
    {
        return [
            'name' => 'Lead de prueba',
            'phone' => '55551234',
            'contact_preference' => 'call',
            'source' => 'test',
        ];
    }
}
