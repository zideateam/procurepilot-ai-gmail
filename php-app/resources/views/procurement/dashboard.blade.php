<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
            <div><p class="text-sm font-medium text-indigo-600">Procurement operations</p><h1 class="text-2xl font-bold tracking-tight text-slate-950">Welcome to your workspace</h1></div>
            <a href="{{ route('procurement.inbox') }}" class="inline-flex items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">Review imported messages</a>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-5 py-7 sm:px-8">
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950"><strong>Mailbox privacy:</strong> ProcurePilot processes only messages labelled <code class="rounded bg-amber-100 px-1.5 py-0.5">ProcurePilot/Incoming</code>. Gmail’s <code>gmail.readonly</code> permission can technically access more of the mailbox; the label remains an application rule.</div>

        @if (session('status'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>@endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-workspace-card><p class="text-sm font-medium text-slate-500">Gmail connection</p><div class="mt-3 flex items-center justify-between"><x-status-badge :status="$connection?->status ?? 'NOT_CONNECTED'" /><a class="text-sm font-semibold text-indigo-700 hover:text-indigo-900" href="{{ route('gmail.settings') }}">Manage</a></div></x-workspace-card>
            <x-workspace-card><p class="text-sm font-medium text-slate-500">Imported messages</p><p class="mt-2 text-3xl font-bold tracking-tight text-slate-950">{{ $messageCount }}</p><p class="mt-1 text-sm text-slate-500">{{ $reviewMessageCount }} need review</p></x-workspace-card>
            <x-workspace-card><p class="text-sm font-medium text-slate-500">Open drafts</p><p class="mt-2 text-3xl font-bold tracking-tight text-slate-950">{{ $draftCount }}</p><a class="mt-1 inline-block text-sm font-medium text-indigo-700 hover:text-indigo-900" href="{{ route('procurement.requisitions.index') }}">View requisitions</a></x-workspace-card>
            <x-workspace-card><p class="text-sm font-medium text-slate-500">Pending approvals</p><p class="mt-2 text-3xl font-bold tracking-tight text-slate-950">{{ $pendingApprovalCount }}</p><p class="mt-1 text-sm text-slate-500">{{ $reviewCount }} require human review</p></x-workspace-card>
        </div>

        <div class="grid gap-6 xl:grid-cols-[1.5fr_1fr]">
            <x-workspace-card title="Recent imported messages">
                <div class="mb-4 flex items-center justify-between"><p class="text-sm text-slate-500">Records already imported by Laravel. Your browser never calls Gmail directly.</p><a class="text-sm font-semibold text-indigo-700 hover:text-indigo-900" href="{{ route('procurement.inbox') }}">View all</a></div>
                <div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500"><tr><th class="pb-3 font-semibold">Subject</th><th class="pb-3 font-semibold">Status</th><th class="pb-3 font-semibold">Received</th><th class="pb-3"></th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($messages as $message)<tr><td class="py-4 font-medium text-slate-800">{{ $message->subject ?: '(no subject)' }}</td><td class="py-4"><x-status-badge :status="$message->status" /></td><td class="py-4 text-slate-500">{{ $message->gmail_internal_at?->format('d M Y, H:i') ?? 'Not available' }}</td><td class="py-4 text-right"><a class="font-semibold text-indigo-700 hover:text-indigo-900" href="{{ route('procurement.messages.show', $message) }}">Open</a></td></tr>@empty<tr><td colspan="4" class="py-8"><x-empty-state title="No imported messages" description="Connect Gmail and run a label-scoped sync when you are ready." /></td></tr>@endforelse</tbody></table></div>
            </x-workspace-card>
            <x-workspace-card title="Last sync">
                @if ($lastSync)
                    <dl class="space-y-4 text-sm"><div><dt class="text-slate-500">Status</dt><dd class="mt-1"><x-status-badge :status="$lastSync->status" /></dd></div><div><dt class="text-slate-500">Messages imported</dt><dd class="mt-1 text-2xl font-bold text-slate-900">{{ $lastSync->messages_imported }}</dd></div><div><dt class="text-slate-500">Finished</dt><dd class="mt-1 font-medium text-slate-700">{{ $lastSync->finished_at?->format('d M Y, H:i') ?? 'In progress' }}</dd></div></dl>
                @else
                    <x-empty-state title="No sync recorded" description="A successful label-scoped Gmail sync will appear here." />
                @endif
            </x-workspace-card>
        </div>
    </div>
</x-app-layout>
