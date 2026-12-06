<?php

namespace Tests\Feature;

use App\Models\GmailConnection;
use App\Models\Organization;
use App\Models\User;
use App\Services\GoogleOAuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GmailOAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['google.client_id' => 'synthetic-client', 'google.client_secret' => 'synthetic-secret', 'google.redirect_uri' => 'http://localhost/gmail/callback']);
    }

    public function test_settings_show_privacy_warning_but_never_refresh_token(): void
    {
        [$organization, $user] = $this->user();
        GmailConnection::create(['organization_id' => $organization->id, 'owner_user_id' => $user->id, 'gmail_account_email' => 'synthetic@example.test', 'refresh_token' => 'never-display-this', 'status' => 'CONNECTED']);

        $this->actingAs($user)->get(route('gmail.settings'))
            ->assertOk()->assertSee('Privacy warning')->assertSee('gmail.readonly')->assertDontSee('never-display-this');
    }

    public function test_mocked_callback_validates_state_and_encrypts_refresh_token(): void
    {
        [, $user] = $this->user();
        $redirect = $this->actingAs($user)->get(route('gmail.connect'));
        $redirect->assertRedirectContains('accounts.google.com');
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertContains('https://www.googleapis.com/auth/gmail.readonly', explode(' ', $query['scope']));

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'synthetic-access', 'refresh_token' => 'synthetic-refresh', 'expires_in' => 3600]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['email' => 'owner@example.test', 'email_verified' => true]),
        ]);
        $this->actingAs($user)->get(route('gmail.callback', ['state' => $query['state'], 'code' => 'synthetic-code']))->assertRedirect(route('gmail.settings'));

        $connection = GmailConnection::firstOrFail();
        $this->assertSame('CONNECTED', $connection->status);
        $this->assertSame('synthetic-refresh', $connection->refresh_token);
        $this->assertNotSame('synthetic-refresh', DB::table('gmail_connections')->whereKey($connection->id)->value('refresh_token'));
    }

    public function test_invalid_state_is_rejected_before_token_exchange(): void
    {
        [, $user] = $this->user();
        Http::fake();
        $this->actingAs($user)->get(route('gmail.connect'));
        $this->actingAs($user)->get(route('gmail.callback', ['state' => 'tampered', 'code' => 'synthetic-code']))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_refresh_failure_marks_connection_for_reconnect(): void
    {
        [$organization, $user] = $this->user();
        $connection = GmailConnection::create(['organization_id' => $organization->id, 'owner_user_id' => $user->id, 'gmail_account_email' => 'owner@example.test', 'refresh_token' => 'synthetic-refresh', 'status' => 'CONNECTED']);
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        try {
            app(GoogleOAuthService::class)->accessToken($connection);
            $this->fail('Refresh failure was accepted.');
        } catch (AuthorizationException) {
            $this->assertSame('NEEDS_RECONNECT', $connection->fresh()->status);
        }
    }

    public function test_disconnect_revokes_mock_token_and_clears_connection(): void
    {
        [$organization, $user] = $this->user();
        $connection = GmailConnection::create(['organization_id' => $organization->id, 'owner_user_id' => $user->id, 'gmail_account_email' => 'owner@example.test', 'refresh_token' => 'synthetic-refresh', 'status' => 'CONNECTED']);
        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response([], 200)]);

        $this->actingAs($user)->post(route('gmail.disconnect'))->assertRedirect(route('gmail.settings'));
        $this->assertSame('DISCONNECTED', $connection->fresh()->status);
        $this->assertNull($connection->fresh()->refresh_token);
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/revoke');
    }

    private function user(): array
    {
        $organization = Organization::create(['name' => 'OAuth Test', 'slug' => 'oauth-test']);

        return [$organization, User::factory()->create(['organization_id' => $organization->id])];
    }
}
