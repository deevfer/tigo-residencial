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
    }

    public function test_active_mobile_number_is_sent_to_zapier(): void
    {
        $this->fakeLookup('active');
        $lead = $this->runLookup();

        $this->assertSame('active', $lead->notification_status);
        $this->assertTrue($lead->lookup_valid);
        $this->assertSame('mobile', $lead->lookup_line_type);
        $this->assertSame('Tigo Guatemala', $lead->lookup_carrier);
        $this->assertSame('sent', $lead->zapier_status);
        Http::assertSentCount(2);
    }

    public function test_reachable_number_stays_in_cms_and_is_not_sent_to_zapier(): void
    {
        $this->fakeLookup('reachable');
        $lead = $this->runLookup();

        $this->assertSame('reachable', $lead->notification_status);
        $this->assertSame('disabled', $lead->zapier_status);
        Http::assertSentCount(1);
    }

    public function test_temporarily_unreachable_mobile_number_stays_in_cms_and_is_not_sent_to_zapier(): void
    {
        $this->fakeLookup('unreachable');
        $lead = $this->runLookup();

        $this->assertSame('unreachable', $lead->notification_status);
        $this->assertSame('disabled', $lead->zapier_status);
        Http::assertSentCount(1);
    }

    public function test_inactive_number_stays_in_cms_and_is_not_sent_to_zapier(): void
    {
        $this->fakeLookup('inactive');
        $lead = $this->runLookup();

        $this->assertSame('inactive', $lead->notification_status);
        $this->assertSame('disabled', $lead->zapier_status);
        Http::assertSentCount(1);
    }

    public function test_invalid_number_stays_in_cms_and_is_not_sent_to_zapier(): void
    {
        Http::fake(['lookups.twilio.com/*' => Http::response([
            'valid' => false,
            'validation_errors' => ['INVALID_BUT_POSSIBLE'],
        ])]);
        $lead = $this->runLookup();

        $this->assertSame('invalid', $lead->notification_status);
        $this->assertFalse($lead->lookup_valid);
        $this->assertSame('disabled', $lead->zapier_status);
    }

    public function test_unknown_status_stays_in_cms_for_manual_review(): void
    {
        $this->fakeLookup('unknown');
        $lead = $this->runLookup();

        $this->assertSame('unknown', $lead->notification_status);
        $this->assertSame('disabled', $lead->zapier_status);
    }

    public function test_valid_mobile_with_carrier_and_60600_is_sent_to_zapier(): void
    {
        $this->fakeLookup('unknown', 60600);
        $lead = $this->runLookup();

        $this->assertSame('line_confirmed', $lead->notification_status);
        $this->assertTrue($lead->lookup_valid);
        $this->assertSame('mobile', $lead->lookup_line_type);
        $this->assertSame('Tigo Guatemala', $lead->lookup_carrier);
        $this->assertSame('sent', $lead->zapier_status);
        Http::assertSentCount(2);
    }

    public function test_active_landline_is_sent_to_zapier(): void
    {
        $this->fakeLookup('active', null, 'landline');
        $lead = $this->runLookup('23012302');

        $this->assertSame('active', $lead->notification_status);
        $this->assertSame('landline', $lead->lookup_line_type);
        $this->assertSame('sent', $lead->zapier_status);
        Http::assertSentCount(2);
    }

    private function runLookup(string $phone = '55551234'): Lead
    {
        $settings = SiteSetting::current();
        $settings->update([
            'lead_notification_channel' => 'lookup',
            'zapier_enabled' => true,
            'zapier_webhook_url' => 'https://hooks.zapier.test/lead',
        ]);
        $lead = Lead::create($this->leadData($phone));

        app(LeadNotificationService::class)->start($lead, $settings);

        return $lead->fresh();
    }

    private function fakeLookup(string $status, ?int $statusError = null, string $lineType = 'mobile'): void
    {
        Http::fake([
            'lookups.twilio.com/*' => Http::response([
                'valid' => true,
                'validation_errors' => null,
                'line_type_intelligence' => [
                    'type' => $lineType,
                    'carrier_name' => 'Tigo Guatemala',
                    'error_code' => null,
                ],
                'line_status' => ['status' => $status, 'error_code' => $statusError],
            ]),
            'hooks.zapier.test/*' => Http::response(['ok' => true]),
        ]);
    }

    private function leadData(string $phone): array
    {
        return [
            'name' => 'Lead de prueba',
            'phone' => $phone,
            'contact_preference' => 'call',
            'source' => 'test',
        ];
    }
}
