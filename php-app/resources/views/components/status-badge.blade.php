@props(['status', 'label' => null])

@php
    $value = (string) $status;
    $tone = match (true) {
        str_contains($value, 'APPROVED'), str_contains($value, 'COMPLETED'), str_contains($value, 'CONNECTED'), str_contains($value, 'DRAFT_OR_REVIEW') => 'bg-emerald-100 text-emerald-800 ring-emerald-200',
        str_contains($value, 'REJECTED'), str_contains($value, 'FAILED'), str_contains($value, 'ERROR') => 'bg-rose-100 text-rose-800 ring-rose-200',
        str_contains($value, 'REVIEW'), str_contains($value, 'PENDING'), str_contains($value, 'RETRY'), str_contains($value, 'BLOCKED') => 'bg-amber-100 text-amber-800 ring-amber-200',
        default => 'bg-slate-100 text-slate-700 ring-slate-200',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset {$tone}"]) }}>
    {{ $label ?? str_replace('_', ' ', $value) }}
</span>
