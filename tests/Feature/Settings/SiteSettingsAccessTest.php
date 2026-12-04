<?php

use App\Models\Setting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

const STORED_CAPI_TOKEN = 'EAAGstoredSecretCapiToken1234567890WXYZ';

beforeEach(function () {
    foreach (['Super Admin', 'Admin', 'Staff', 'Agent', 'Editor Konten'] as $roleName) {
        Role::findOrCreate($roleName);
    }
});

dataset('site settings routes', [
    'pixel page' => ['GET', '/settings/pixel'],
    'pixel update' => ['PUT', '/settings/pixel'],
    'whatsapp page' => ['GET', '/settings/whatsapp'],
    'whatsapp update' => ['PUT', '/settings/whatsapp'],
]);

dataset('internal roles other than super admin', ['Admin', 'Staff', 'Agent', 'Editor Konten', null]);

function siteSettingsSuperAdmin(): User
{
    return User::factory()->create()->assignRole('Super Admin');
}

test('internal roles other than super admin are forbidden from site settings', function (?string $roleName, string $method, string $path) {
    Setting::set('meta_access_token', STORED_CAPI_TOKEN);
    Setting::set('whatsapp_number', '6281111111111');

    $user = User::factory()->create();
    if ($roleName !== null) {
        $user->assignRole($roleName);
    }

    $this->actingAs($user)
        ->call($method, $path, ['whatsapp_number' => '6289999999999', 'gtm_id' => 'GTM-EVIL', 'meta_access_token' => 'hijacked'])
        ->assertForbidden();

    expect(Setting::get('meta_access_token'))->toBe(STORED_CAPI_TOKEN)
        ->and(Setting::get('whatsapp_number'))->toBe('6281111111111')
        ->and(Setting::get('gtm_id'))->toBeNull();
})->with('internal roles other than super admin')->with('site settings routes');

test('super admin can open and save site settings', function () {
    $this->actingAs(siteSettingsSuperAdmin());

    $this->get('/settings/pixel')->assertOk();
    $this->get('/settings/whatsapp')->assertOk();

    $this->put('/settings/pixel', ['gtm_id' => 'GTM-ABC123', 'gtm_enabled' => true])
        ->assertRedirect(route('pixel.edit'));
    $this->put('/settings/whatsapp', ['whatsapp_number' => '0812 3456 789'])
        ->assertRedirect(route('whatsapp.edit'));

    expect(Setting::get('gtm_id'))->toBe('GTM-ABC123')
        ->and(Setting::get('whatsapp_number'))->toBe('628123456789');
});

test('the pixel page never sends the full capi token', function () {
    Setting::set('meta_access_token', STORED_CAPI_TOKEN);

    $response = $this->actingAs(siteSettingsSuperAdmin())->get('/settings/pixel');

    $response->assertOk()
        ->assertDontSee(STORED_CAPI_TOKEN, false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.meta_access_token_masked', '••••••••WXYZ')
            ->missing('settings.meta_access_token'));
});

test('saving the pixel form without a new token keeps the stored token', function (?string $emptyToken) {
    Setting::set('meta_access_token', STORED_CAPI_TOKEN);

    $this->actingAs(siteSettingsSuperAdmin())
        ->put('/settings/pixel', ['meta_pixel_id' => '123456789', 'meta_access_token' => $emptyToken])
        ->assertRedirect(route('pixel.edit'));

    expect(Setting::get('meta_access_token'))->toBe(STORED_CAPI_TOKEN)
        ->and(Setting::get('meta_pixel_id'))->toBe('123456789');
})->with(['empty string' => '', 'missing' => null]);

test('super admin can replace or clear the stored token', function () {
    Setting::set('meta_access_token', STORED_CAPI_TOKEN);
    $this->actingAs(siteSettingsSuperAdmin());

    $this->put('/settings/pixel', ['meta_access_token' => 'EAAGbrandNewToken'])->assertRedirect();
    expect(Setting::get('meta_access_token'))->toBe('EAAGbrandNewToken');

    $this->put('/settings/pixel', ['clear_meta_access_token' => true])->assertRedirect();
    expect(Setting::get('meta_access_token'))->toBe('');
});

test('only super admin is told it can manage site settings', function (string $roleName, bool $expected) {
    $user = User::factory()->create()->assignRole($roleName);

    $this->actingAs($user)
        ->get('/settings/profile')
        ->assertInertia(fn (Assert $page) => $page->where('canManageSiteSettings', $expected));
})->with([
    ['Super Admin', true],
    ['Admin', false],
    ['Staff', false],
]);
