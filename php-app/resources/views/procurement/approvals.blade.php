<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-sm font-medium text-indigo-600">Authorized human decisions</p>
            <h1 class="text-2xl font-bold tracking-tight text-slate-950">Approval inbox</h1>
            <p class="mt-1 text-sm text-slate-500">Record a human decision. This never issues a purchase order.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-5 px-5 py-7 sm:px-8">
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
        @endif

        @forelse ($steps as $step)
            <x-workspace-card>
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-lg font-bold text-slate-950">{{ $step->requisition->reference }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $step->requisition->department }} · {{ $step->requisition->currency }} {{ $step->requisition->estimated_total }}</p>
                        <p class="mt-3 text-sm text-slate-500">Required role: {{ str_replace('_', ' ', $step->required_role) }}</p>
                    </div>
                    <x-status-badge :status="$step->status" />
                </div>
                <form class="mt-5 border-t border-slate-100 pt-5" method="POST" action="{{ route('procurement.approvals.decide', $step) }}">
                    @csrf
                    <label class="text-sm font-medium text-slate-700" for="note-{{ $step->id }}">Decision note <span class="font-normal text-slate-400">(optional)</span></label>
                    <textarea id="note-{{ $step->id }}" name="note" maxlength="1000" class="mt-2 w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" rows="3" placeholder="Add your human review note"></textarea>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <button name="decision" value="APPROVED" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2">Approve requisition</button>
                        <button name="decision" value="REJECTED" class="rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-2">Reject requisition</button>
                    </div>
                </form>
            </x-workspace-card>
        @empty
            <x-empty-state title="No pending approvals" description="Submitted requisitions requiring your role will appear here." />
        @endforelse
    </div>
</x-app-layout>
