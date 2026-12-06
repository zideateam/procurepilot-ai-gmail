<?php

namespace App\Http\Controllers;

use App\Models\GmailConnection;
use App\Services\GoogleOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GmailConnectionController extends Controller
{
    public function show(Request $request): View
    {
        return view('gmail.settings', ['connection' => GmailConnection::where('organization_id', $request->user()->organization_id)->first()]);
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
}
