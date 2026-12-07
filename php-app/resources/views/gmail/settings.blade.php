<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Gmail connection</h2></x-slot>
    <div class="py-12"><div class="max-w-3xl mx-auto sm:px-6 lg:px-8"><div class="bg-white shadow-sm sm:rounded-lg p-6 space-y-5">
        <div class="rounded border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <strong>Privacy warning:</strong> ProcurePilot processes only messages with the allowed label <code>ProcurePilot/Incoming</code>. Google’s restricted <code>gmail.readonly</code> permission can technically read more mailbox content than that label; the label is an application rule, not an OAuth boundary. Do not connect a mailbox until you understand and accept this limitation.
        </div>
        <p class="text-sm text-gray-600">No Gmail content is imported on this page. Connection enables a later, separately approved sync phase.</p>
        @if ($errors->has('gmail'))<p class="text-sm text-red-600">{{ $errors->first('gmail') }}</p>@endif
        @if (session('status'))<p class="text-sm text-green-700">{{ session('status') }}</p>@endif
        @if ($connection)
            <dl class="grid grid-cols-1 gap-3 text-sm"><div><dt class="font-medium">Account email</dt><dd>{{ $connection->gmail_account_email }}</dd></div><div><dt class="font-medium">Allowed label</dt><dd>{{ $connection->label_name }}</dd></div><div><dt class="font-medium">Connection status</dt><dd>{{ $connection->status }}</dd></div><div><dt class="font-medium">Last sync</dt><dd>{{ $lastSync?->status ?? 'No sync recorded' }} {{ $lastSync ? '— '.$lastSync->messages_imported.' imported' : '' }}</dd></div></dl>
            @if ($connection->status === 'NEEDS_RECONNECT')<a class="underline text-indigo-700" href="{{ route('gmail.connect') }}">Reconnect Gmail</a>@endif
            @if ($connection->status === 'CONNECTED')<form method="POST" action="{{ route('gmail.sync-now') }}">@csrf <x-primary-button>Sync Now</x-primary-button></form>@endif
            @if (in_array($connection->status, ['NEEDS_RECONNECT', 'FAILED_RETRYABLE']))<p class="text-sm text-red-700">Gmail synchronization needs attention. Reconnect if authorization was revoked; otherwise wait for the bounded retry or ask an administrator.</p>@endif
            <form method="POST" action="{{ route('gmail.disconnect') }}">@csrf <x-danger-button>Disconnect Gmail</x-danger-button></form>
        @else
            <a class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700" href="{{ route('gmail.connect') }}">Connect one personal Gmail account</a>
        @endif
    </div></div></div>
</x-app-layout>
