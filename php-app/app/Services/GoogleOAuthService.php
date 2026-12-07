<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\GmailConnection;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleOAuthService
{
    private const STATE_SESSION_KEY = 'procurepilot.gmail_oauth_state';

    public function authorizationUrl(User $user): string
    {
        if (GmailConnection::where('organization_id', $user->organization_id)->where('status', 'CONNECTED')->exists()) {
            throw new AuthorizationException('Only one connected personal Gmail account is allowed per organization.');
        }

        $state = Str::random(64);
        session()->put(self::STATE_SESSION_KEY, [
            'state_hash' => hash('sha256', $state),
            'user_id' => $user->id,
            'organization_id' => $user->organization_id,
            'expires_at' => now()->addSeconds(config('google.state_ttl_seconds'))->timestamp,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('google.client_id'),
            'redirect_uri' => config('google.redirect_uri'),
            'response_type' => 'code',
            'scope' => implode(' ', config('google.scopes')),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public function complete(User $user, string $state, string $code): GmailConnection
    {
        $stored = session()->pull(self::STATE_SESSION_KEY);
        if (! is_array($stored) || ! isset($stored['state_hash'], $stored['expires_at']) || ! hash_equals($stored['state_hash'], hash('sha256', $state)) || $stored['user_id'] !== $user->id || $stored['organization_id'] !== $user->organization_id || now()->timestamp > $stored['expires_at']) {
            throw new AuthorizationException('The OAuth state is invalid or expired. Start the connection again.');
        }

        $token = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('google.client_id'),
            'client_secret' => config('google.client_secret'),
            'redirect_uri' => config('google.redirect_uri'),
            'grant_type' => 'authorization_code',
        ])->throw()->json();
        if (empty($token['refresh_token']) || empty($token['access_token'])) {
            throw new RuntimeException('Google did not return the required OAuth tokens.');
        }
        $profile = Http::withToken($token['access_token'])->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
        if (empty($profile['email']) || empty($profile['email_verified'])) {
            throw new RuntimeException('Google did not provide a verified mailbox email.');
        }
        if (GmailConnection::where('organization_id', $user->organization_id)->where('status', 'CONNECTED')->exists()) {
            throw new AuthorizationException('Only one connected personal Gmail account is allowed per organization.');
        }

        $connection = GmailConnection::updateOrCreate(
            ['organization_id' => $user->organization_id, 'gmail_account_email' => strtolower($profile['email'])],
            ['owner_user_id' => $user->id, 'refresh_token' => $token['refresh_token'], 'token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)), 'status' => 'CONNECTED']
        );
        $this->audit($connection, $user, 'gmail.connected');

        return $connection;
    }

    public function accessToken(GmailConnection $connection): string
    {
        if ($connection->status !== 'CONNECTED' || ! $connection->refresh_token) {
            $connection->forceFill(['status' => 'NEEDS_RECONNECT'])->save();
            throw new AuthorizationException('Gmail requires reconnection.');
        }
        try {
            $token = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('google.client_id'), 'client_secret' => config('google.client_secret'), 'refresh_token' => $connection->refresh_token, 'grant_type' => 'refresh_token',
            ])->throw()->json();
        } catch (ConnectionException|RequestException $exception) {
            $connection->forceFill(['status' => 'NEEDS_RECONNECT'])->save();
            throw new AuthorizationException('Gmail requires reconnection.');
        }
        $connection->forceFill(['token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600))])->save();

        return $token['access_token'];
    }

    public function disconnect(GmailConnection $connection, User $user): void
    {
        if ($connection->organization_id !== $user->organization_id || $connection->owner_user_id !== $user->id) {
            throw new AuthorizationException('You cannot disconnect this Gmail account.');
        }
        if ($connection->refresh_token) {
            Http::asForm()->post('https://oauth2.googleapis.com/revoke', ['token' => $connection->refresh_token]);
        }
        $connection->forceFill(['refresh_token' => null, 'token_expires_at' => null, 'sync_cursor' => null, 'sync_lease_token' => null, 'sync_lease_expires_at' => null, 'status' => 'DISCONNECTED'])->save();
        $this->audit($connection, $user, 'gmail.disconnected');
    }

    private function audit(GmailConnection $connection, User $user, string $event): void
    {
        AuditEvent::create(['organization_id' => $connection->organization_id, 'actor_user_id' => $user->id, 'event_type' => $event, 'auditable_type' => GmailConnection::class, 'auditable_id' => $connection->id, 'occurred_at' => now()]);
    }
}
