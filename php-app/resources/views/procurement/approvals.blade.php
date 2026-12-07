<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Approval inbox</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @if (session('status'))
                <div class="bg-green-50 p-3">{{ session('status') }}</div>
            @endif

            @forelse ($steps as $step)
                <div class="bg-white p-6 shadow rounded">
                    <b>{{ $step->requisition->reference }}</b>
                    — {{ $step->requisition->currency }} {{ $step->requisition->estimated_total }}

                    <form class="mt-3" method="POST" action="{{ route('procurement.approvals.decide', $step) }}">
                        @csrf
                        <textarea name="note" maxlength="1000" class="w-full" placeholder="Decision note (optional)"></textarea>
                        <button name="decision" value="APPROVED" class="mt-2 px-3 py-2 bg-green-700 text-white rounded">Approve</button>
                        <button name="decision" value="REJECTED" class="mt-2 px-3 py-2 bg-red-700 text-white rounded">Reject</button>
                    </form>

                    <p class="text-sm mt-2">This records a human decision only; it never issues a purchase order.</p>
                </div>
            @empty
                <div class="bg-white p-6 shadow rounded">No pending approvals.</div>
            @endforelse
        </div>
    </div>
</x-app-layout>
