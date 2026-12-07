<?php

namespace App\Http\Controllers;

use App\Jobs\SyncGmailConnectionJob;
use App\Models\GmailConnection;
use App\Models\GmailSyncRun;
use App\Services\GoogleOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GmailConnectionController extends Controller
{
    public function show(Request $request): View
    {
        $connection = GmailConnection::where('organization_id', $request->user()->organization_id)->first();

        return view('gmail.settings', [
            'connection' => $connection,
            'lastSync' => $connection ? GmailSyncRun::where('gmail_connection_id', $connection->id)->latest()->first() : null,
        ]);
    }

    public function connect(Request $request, GoogleOAuthService $oauth): RedirectResponse
    {
        return redirect()->away($oauth->authorizationUrl($request->user()));
    }

    public function callback(Request $request, GoogleOAuthService $oauth): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()->route('gmail.settings')->withErrors(['gmail' => 'Google authorization was not completed.']);
        }
        $request->validate(['state' => ['required', 'string'], 'code' => ['required', 'string']]);
        $oauth->complete($request->user(), $request->string('state')->toString(), $request->string('code')->toString());

        return redirect()->route('gmail.settings')->with('status', 'Gmail connection saved.');
    }

    public function disconnect(Request $request, GoogleOAuthService $oauth): RedirectResponse
    {
        $connection = GmailConnection::where('organization_id', $request->user()->organization_id)->firstOrFail();
        $oauth->disconnect($connection, $request->user());

        return redirect()->route('gmail.settings')->with('status', 'Gmail connection removed.');
    }

    public function syncNow(Request $request): RedirectResponse
    {
        $connection = GmailConnection::where('organization_id', $request->user()->organization_id)->where('owner_user_id', $request->user()->id)->where('status', 'CONNECTED')->firstOrFail();
        SyncGmailConnectionJob::dispatch($connection->id);

        return redirect()->route('gmail.settings')->with('status', 'Sync queued. Gmail content is processed only by the label-scoped worker.');
    }
}
