@props(['title', 'description'])

<div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center">
    <p class="font-semibold text-slate-700">{{ $title }}</p>
    <p class="mt-1 text-sm text-slate-500">{{ $description }}</p>
</div>
