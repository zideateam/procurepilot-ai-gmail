@php
    $user = auth()->user();
    $canApprove = $user && ($user->hasRole('finance_approver') || $user->hasRole('administrator'));
    $navItem = 'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-slate-900';
    $activeItem = 'bg-white/15 text-white';
    $inactiveItem = 'text-slate-300 hover:bg-white/10 hover:text-white';
@endphp

<div x-data="{ open: false }">
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-40 bg-slate-950/50 lg:hidden" @click="open = false"></div>

    <aside :class="open ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-slate-800 bg-slate-950 px-4 py-5 shadow-2xl transition-transform duration-200 lg:translate-x-0">
        <div class="flex items-center justify-between px-2">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3 text-white">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-500 text-lg font-black shadow-lg shadow-indigo-900/50">P</span>
                <span>
                    <span class="block text-base font-bold tracking-tight">ProcurePilot</span>
                    <span class="block text-xs text-slate-400">Procurement workspace</span>
                </span>
            </a>
            <button class="rounded-lg p-2 text-slate-300 hover:bg-white/10 lg:hidden" @click="open = false" aria-label="Close navigation">×</button>
        </div>

        <nav class="mt-9 space-y-1" aria-label="Main navigation">
            <a href="{{ route('dashboard') }}" class="{{ $navItem }} {{ request()->routeIs('dashboard') ? $activeItem : $inactiveItem }}"><span>▦</span><span>Dashboard</span></a>
            <a href="{{ route('procurement.inbox') }}" class="{{ $navItem }} {{ request()->routeIs('procurement.inbox', 'procurement.messages.*') ? $activeItem : $inactiveItem }}"><span>✉</span><span>Imported inbox</span></a>
            <a href="{{ route('procurement.requisitions.index') }}" class="{{ $navItem }} {{ request()->routeIs('procurement.requisitions.*') ? $activeItem : $inactiveItem }}"><span>▤</span><span>Requisitions</span></a>
            @if ($canApprove)
                <a href="{{ route('procurement.approvals') }}" class="{{ $navItem }} {{ request()->routeIs('procurement.approvals*') ? $activeItem : $inactiveItem }}"><span>✓</span><span>Approval inbox</span></a>
            @endif

            <p class="px-3 pt-6 text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-500">Workspace</p>
            <a href="{{ route('gmail.settings') }}" class="{{ $navItem }} {{ request()->routeIs('gmail.*') ? $activeItem : $inactiveItem }}"><span>⚙</span><span>Gmail settings</span></a>
        </nav>

        <div class="mt-auto border-t border-slate-800 pt-4">
            <a href="{{ route('profile.edit') }}" class="{{ $navItem }} {{ request()->routeIs('profile.edit') ? $activeItem : $inactiveItem }}">
                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-slate-700 text-xs font-bold">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <span class="min-w-0"><span class="block truncate">{{ $user->name }}</span><span class="block truncate text-xs font-normal text-slate-400">Profile</span></span>
            </a>
            <form method="POST" action="{{ route('logout') }}" class="mt-1">
                @csrf
                <button class="{{ $navItem }} w-full {{ $inactiveItem }}" type="submit"><span>↪</span><span>Sign out</span></button>
            </form>
        </div>
    </aside>

    <div class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-5 shadow-sm lg:hidden">
        <button class="rounded-xl p-2 text-slate-700 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500" @click="open = true" aria-label="Open navigation">☰</button>
        <a href="{{ route('dashboard') }}" class="font-bold tracking-tight text-slate-900">ProcurePilot</a>
        <a href="{{ route('profile.edit') }}" class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-100 text-sm font-bold text-indigo-700">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</a>
    </div>
</div>
