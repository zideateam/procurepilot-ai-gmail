# Gmail label-specific synchronization (Phase 04)

## What this phase does

Laravel resolves the exact ID of `ProcurePilot/Incoming`, then calls Gmail
`messages.list` with that ID in `labelIds`. It fetches a candidate using
`messages.get` only after Gmail returns it from that scoped list and confirms
the returned message still carries the saved label ID. It never uses unread
status as a checkpoint and does not scan the inbox.

The first run is a dry-run preview for the previous 30 days by default. It
creates no Gmail message or ingestion records. A human must explicitly use
`--confirm-historical` to permit that initial import. Later runs store a
server-side sync timestamp and use the same label-only workflow. The per-run
cap defaults to 100 and is bounded to 500.

`attachments.get` is available only through the PHP Gmail adapter. It is not
called in this phase because safe MIME/attachment validation is Phase 05; no
attachment is downloaded merely because it exists.

## One safe path

`POST /gmail/sync-now` and the scheduled `gmail:sync-procurement` command both
queue `SyncGmailConnectionJob`. The job calls `GmailSyncService`. A durable
MySQL lease prevents a manual request and the five-minute poll from running for
the same Gmail connection at once. Unique database constraints on connection +
Gmail message ID and on ingestion job message ID prevent duplicate ingestion.

## Operations

Register Laravel's scheduler with cPanel once per minute (replace the paths):

```text
* * * * * /path/to/php /path/to/procurepilot/php-app/artisan schedule:run >> /dev/null 2>&1
```

Laravel runs `gmail:sync-procurement` every five minutes with
`withoutOverlapping`. Useful safe commands are:

```text
php artisan gmail:sync-procurement --dry-run
php artisan gmail:sync-procurement --confirm-historical
php artisan schedule:list
```

Before enabling a real schedule, verify the cPanel PHP version and extensions,
Composer's production install, database migration, queue worker/cron behavior,
and writable Laravel `storage` directories. Run the preview first and inspect
only its counts and states; do not put mailbox content, OAuth tokens, or API
keys in screenshots or logs.

## Troubleshooting and safety states

| Symptom | Safe response |
| --- | --- |
| Required label missing | Sync stops; create or rename exactly `ProcurePilot/Incoming`, then retry. |
| Expired/revoked OAuth token | Connection is marked `NEEDS_RECONNECT`; reconnect through the owner’s UI. |
| Gmail 429 or 5xx | A sanitized retryable processing error is stored; later job retry policy must remain bounded. |
| Empty label | Sync completes with zero imported messages. |
| Duplicate job/retry | Existing message and ingestion-job unique records are reused. |
| Lease already active | The second request returns `ALREADY_RUNNING` and fetches nothing. |

`gmail.readonly` is a restricted OAuth scope. The application label filter is
not a Google OAuth scope boundary: technically the token may be able to read
more than the allowed label. This project relies on PHP enforcement, audit,
and user consent; it never grants Gmail, OAuth, or mailbox access to Render.
Render receives no Gmail data in this phase. No real mailbox was accessed while
building or testing this feature.
