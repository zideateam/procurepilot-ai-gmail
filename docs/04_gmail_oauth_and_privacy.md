# Google OAuth and Personal Gmail Privacy

## Phase 03 boundary

This phase builds PHP-side OAuth plumbing and mocked tests only. No Google Cloud
project was created, no OAuth browser consent was opened, and no Gmail content
was read.

## Google Cloud setup checklist

1. Create or select a Google Cloud project owned by the mailbox owner.
2. Configure the OAuth consent screen as **External** for personal-Gmail testing,
   add the mailbox owner as a test user, and publish no public claim until Google
   verification requirements are understood.
3. Create a Web application OAuth client. Register the exact HTTPS production
   callback and the exact local/UAT callback separately; do not use a wildcard.
4. Store the client ID, client secret and callback URL only in the PHP server
   environment. Put placeholders—not real values—in `.env.example`.
5. Configure the restricted `https://www.googleapis.com/auth/gmail.readonly`
   scope only because body and attachment reading requires it. Add `openid` and
   `email` only to identify the connected Google account.
6. Explain during consent that `gmail.readonly` is restricted and can technically
   grant access beyond the selected label. `ProcurePilot/Incoming` is an
   application filtering rule, not an OAuth scope boundary.
7. Test redirect URI, state rejection, token expiry, revocation, disconnect and
   reconnection with a test account before any personal mailbox is connected.

## Application controls

- Only one connected personal Gmail account is permitted per organization.
- OAuth state is random, session-bound, user-bound, organization-bound and
  expires after ten minutes by default.
- Refresh tokens use Laravel's encrypted model cast and are never rendered by
  the settings UI or logged.
- Token refresh failure changes the connection to `NEEDS_RECONNECT`; it never
  bypasses consent or silently retries forever.
- Disconnect asks Google to revoke the stored refresh token, clears local token,
  cursor and lease fields, and records a local audit event.
- The settings page states the label, account email and status, plus the
  restricted-scope privacy warning. It imports no message content.

## Required environment variables

```text
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=https://example.test/gmail/callback
GOOGLE_OAUTH_STATE_TTL=600
```

Do not commit real values. For production, use the final HTTPS cPanel URL. For
UAT, use a separate registered callback and test client where practical.

## Limitations and live-action prerequisites

Google may require OAuth verification and potentially a security assessment for
restricted Gmail scopes. Test-user limits, consent-screen publishing status and
Google user-data policies must be confirmed before external use. A live OAuth
authorization, real mailbox connection, or Gmail synchronization requires the
mailbox owner's separate approval.
