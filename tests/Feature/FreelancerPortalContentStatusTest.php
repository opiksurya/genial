<?php

use App\Models\ContentPlan;
use App\Models\Freelancer;

beforeEach(function () {
    $this->freelancer = Freelancer::create(['name' => 'Budi Santoso', 'role' => 'Desainer', 'status' => 'active']);

    $this->contentPlan = function (array $attributes = []): ContentPlan {
        return ContentPlan::create(array_merge([
            'title' => 'Video promo',
            'scheduled_date' => '2026-12-10',
            'freelancer_id' => $this->freelancer->id,
            'freelancer_status' => 'assigned',
            'payout_status' => 'unpaid',
        ], $attributes));
    };

    $this->statusUrl = fn (ContentPlan $plan): string => route('freelancer.portal.updateContentStatus', [$this->freelancer->access_token, $plan]);
    $this->submitUrl = fn (ContentPlan $plan): string => route('freelancer.portal.submitContent', [$this->freelancer->access_token, $plan]);
});

test('freelancer can move their content through the allowed statuses', function (string $status) {
    $plan = ($this->contentPlan)();

    $this->put(($this->statusUrl)($plan), ['status' => $status])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($plan->fresh()->freelancer_status)->toBe($status);
})->with(['assigned', 'in_progress', 'submitted', 'revision']);

test('freelancer cannot approve their own content', function () {
    $plan = ($this->contentPlan)(['freelancer_status' => 'submitted']);

    $this->put(($this->statusUrl)($plan), ['status' => 'approved'])
        ->assertSessionHasErrors('status');

    expect($plan->fresh())
        ->freelancer_status->toBe('submitted')
        ->payout_status->toBe('unpaid');
});

test('freelancer cannot change the status of approved or paid content', function (array $state) {
    $plan = ($this->contentPlan)($state);

    $this->put(($this->statusUrl)($plan), ['status' => 'revision'])
        ->assertSessionHasErrors('status');

    expect($plan->fresh()->freelancer_status)->toBe($state['freelancer_status']);
})->with([
    'approved, awaiting payout' => [['freelancer_status' => 'approved', 'payout_status' => 'approved']],
    'approved and paid' => [['freelancer_status' => 'approved', 'payout_status' => 'paid']],
    'paid only' => [['freelancer_status' => 'submitted', 'payout_status' => 'paid']],
]);

test('freelancer cannot resubmit approved content', function () {
    $plan = ($this->contentPlan)([
        'freelancer_status' => 'approved',
        'payout_status' => 'approved',
        'submission_link' => 'https://drive.google.com/final',
    ]);

    $this->post(($this->submitUrl)($plan), ['submission_link' => 'https://drive.google.com/other'])
        ->assertSessionHasErrors('status');

    expect($plan->fresh())
        ->freelancer_status->toBe('approved')
        ->submission_link->toBe('https://drive.google.com/final');
});

test('freelancer can still submit content that is not approved yet', function () {
    $plan = ($this->contentPlan)(['freelancer_status' => 'revision']);

    $this->post(($this->submitUrl)($plan), ['submission_link' => 'https://drive.google.com/v2'])
        ->assertSessionHasNoErrors();

    expect($plan->fresh())
        ->freelancer_status->toBe('submitted')
        ->submission_link->toBe('https://drive.google.com/v2');
});
