<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-sm font-medium text-indigo-600">Mailbox connection</p>
            <h1 class="text-2xl font-bold tracking-tight text-slate-950">Gmail settings</h1>
            <p class="mt-1 text-sm text-slate-500">Manage the one authorized personal Gmail connection.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6 px-5 py-7 sm:px-8">
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950">
            <strong>Privacy warning:</strong> ProcurePilot processes only messages carrying <code class="rounded bg-amber-100 px-1.5 py-0.5">ProcurePilot/Incoming</code>.
            Google’s restricted <code>gmail.readonly</code> scope can technically read more mailbox content than that label. The label is an application rule, not an OAuth boundary.
        </div>

        @if ($errors->has('gmail'))
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first('gmail') }}</div>
        @endif

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        <x-workspace-card title="Connection status">
            @if ($connection)
                <div class="grid gap-5 sm:grid-cols-2">
                    <div><p class="text-sm text-slate-500">Authorized account</p><p class="mt-1 font-semibold text-slate-900">{{ $connection->gmail_account_email }}</p></div>
                    <div><p class="text-sm text-slate-500">Allowed label</p><p class="mt-1 font-semibold text-slate-900">{{ $connection->label_name }}</p></div>
                    <div><p class="text-sm text-slate-500">Connection</p><p class="mt-2"><x-status-badge :status="$connection->status" /></p></div>
                    <div><p class="text-sm text-slate-500">Latest sync</p><p class="mt-1 font-semibold text-slate-900">{{ $lastSync?->status ?? 'No sync recorded' }}</p><p class="mt-1 text-sm text-slate-500">{{ $lastSync ? $lastSync->messages_imported.' message(s) imported' : '' }}</p></div>
                </div>

                <div class="mt-6 flex flex-wrap gap-3 border-t border-slate-100 pt-5">
                    @if ($connection->status === 'CONNECTED')
                        <form method="POST" action="{{ route('gmail.sync-now') }}">@csrf<button class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Sync now</button></form>
                    @endif
                    @if ($connection->status === 'NEEDS_RECONNECT')
                        <a class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700" href="{{ route('gmail.connect') }}">Reconnect Gmail</a>
                    @endif
                    <form method="POST" action="{{ route('gmail.disconnect') }}">@csrf<button class="rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">Disconnect Gmail</button></form>
                </div>
            @else
                <x-empty-state title="No Gmail account connected" description="Connect one explicitly authorized personal Gmail account when you accept the privacy limitation above." />
                <a class="mt-5 inline-flex rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700" href="{{ route('gmail.connect') }}">Connect Gmail</a>
            @endif
        </x-workspace-card>
    </div>
</x-app-layout>
