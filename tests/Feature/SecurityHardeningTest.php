<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_ui_playground(): void
    {
        $this->get('/2')->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_ui_playground(): void
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $user = User::factory()->create();
        $user->assignRole(Role::where('name', 'administrator')->first());

        $this->actingAs($user)->get('/2')->assertOk();
    }

    public function test_public_cache_clear_token_routes_are_gone(): void
    {
        $this->get('/api/clear-permissions/delegate-clear-2024')->assertNotFound();
        $this->get('/api/clear-cache/delegate-clear-2024')->assertNotFound();
    }

    public function test_debug_toggle_routes_are_gone(): void
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);
        $user = User::factory()->create();
        $user->assignRole(Role::where('name', 'administrator')->first());

        $this->actingAs($user)
            ->post('/system-actions/debug-on')
            ->assertNotFound();
    }

    public function test_login_sends_security_headers(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(self), geolocation=()');
    }

    public function test_cors_does_not_allow_unknown_browser_origin(): void
    {
        $this->call('OPTIONS', '/mcp/tasks', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_oauth_registration_rejects_unknown_redirect_outside_local(): void
    {
        config(['mcp.redirect_domains' => ['*']]);
        $this->app['env'] = 'production';

        $this->postJson('/oauth/register', [
            'client_name' => 'Evil',
            'redirect_uris' => ['https://evil.example/callback'],
        ])->assertStatus(422);
    }

    public function test_oauth_registration_allows_grok_redirect(): void
    {
        config(['mcp.redirect_domains' => ['*']]);
        $this->app['env'] = 'production';

        $this->postJson('/oauth/register', [
            'client_name' => 'Grok',
            'redirect_uris' => ['https://grok.com/oauth/callback'],
        ])->assertCreated();
    }

    public function test_public_registration_is_disabled_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();
    }
}
