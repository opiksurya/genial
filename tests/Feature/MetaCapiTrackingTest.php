<?php

use App\Models\Setting;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Setting::set('meta_enabled', '1');
    Setting::set('meta_pixel_id', '1234567890');
    Setting::set('meta_access_token', 'capi-secret-token');

    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
});

/**
 * The payload the WhatsApp click listener in use-meta-pixel.ts sends.
 *
 * @return array<string, mixed>
 */
function whatsappLeadPayload(array $overrides = []): array
{
    return array_merge([
        'event_name' => 'Lead',
        'event_id' => 'lead_wa_1733300000000_abc123',
        'source_url' => 'https://genialdigitalsolution.com/',
        'custom_data' => [
            'content_name' => 'WhatsApp Contact Click',
            'currency' => 'IDR',
            'value' => 0.00,
        ],
    ], $overrides);
}

test('the WhatsApp lead event from the public site is forwarded with the token in the body', function () {
    $this->postJson(route('meta.capi.track'), whatsappLeadPayload())
        ->assertOk()
        ->assertJson(['success' => true]);

    Http::assertSent(function (Request $request) {
        $event = $request['data'][0];

        return $request->url() === 'https://graph.facebook.com/v19.0/1234567890/events'
            && ! str_contains($request->url(), 'access_token')
            && $request['access_token'] === 'capi-secret-token'
            && $event['event_name'] === 'Lead'
            && $event['event_id'] === 'lead_wa_1733300000000_abc123'
            && $event['custom_data']['content_name'] === 'WhatsApp Contact Click';
    });
});

test('events outside the allow list are rejected and never reach Meta', function (string $eventName) {
    $this->postJson(route('meta.capi.track'), whatsappLeadPayload([
        'event_name' => $eventName,
        'custom_data' => ['value' => 9999999, 'currency' => 'IDR'],
    ]))->assertUnprocessable()->assertJsonValidationErrors('event_name');

    Http::assertNothingSent();
})->with(['Purchase', 'CompleteRegistration', 'AddToCart', 'lead']);

test('client supplied value, currency and unknown custom_data keys are dropped', function () {
    $this->postJson(route('meta.capi.track'), whatsappLeadPayload([
        'custom_data' => [
            'content_name' => 'WhatsApp Contact Click',
            'value' => 9999999,
            'currency' => 'USD',
            'order_id' => 'fake-order',
        ],
    ]))->assertOk();

    Http::assertSent(function (Request $request) {
        $customData = $request['data'][0]['custom_data'];

        return array_keys($customData) === ['currency', 'value', 'content_name']
            && $customData['currency'] === 'IDR'
            && (float) $customData['value'] === 0.0
            && $customData['content_name'] === 'WhatsApp Contact Click';
    });
});

test('the tracking endpoint answers 429 after too many requests', function () {
    foreach (range(1, 20) as $attempt) {
        $this->postJson(route('meta.capi.track'), whatsappLeadPayload())->assertOk();
    }

    $this->postJson(route('meta.capi.track'), whatsappLeadPayload())->assertTooManyRequests();
});

test('the public audit form answers 429 after too many submissions', function () {
    $form = [
        'name' => 'Budi',
        'whatsapp' => '081234567890',
        'website_marketplace' => 'shopee.co.id/budi',
        'business_type' => 'Fashion',
        'target_sales' => '50 juta',
    ];

    foreach (range(1, 5) as $attempt) {
        $this->post(route('audit.request'), $form)->assertRedirect();
    }

    $this->post(route('audit.request'), $form)->assertTooManyRequests();

    $this->assertDatabaseCount('audit_requests', 5);
    Http::assertSent(fn (Request $request) => $request['access_token'] === 'capi-secret-token'
        && ! str_contains($request->url(), 'access_token')
        && $request['data'][0]['event_name'] === 'Lead');
});
