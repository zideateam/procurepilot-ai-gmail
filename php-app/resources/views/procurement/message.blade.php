@php
    $fields = $extraction?->extracted_fields['fields'] ?? [];
    $classification = $analysis['classification'] ?? [];
    $citations = $analysis['policy_citations'] ?? [];
    $confidence = isset($classification['confidence']) ? round(((float) $classification['confidence']) * 100) : null;
    $items = $fields['items']['value'] ?? [];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div><a class="text-sm font-semibold text-indigo-700 hover:text-indigo-900" href="{{ route('procurement.inbox') }}">← Imported inbox</a><h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-950">{{ $message->subject ?: '(no subject)' }}</h1><p class="mt-1 text-sm text-slate-500">Review the extracted facts, policy guidance, and human decision options.</p></div><div class="flex flex-wrap gap-2"><x-status-badge :status="$message->status" label="Message: ".str_replace('_', ' ', $message->status) /><x-status-badge :status="$ingestion?->workflow_stage ?? 'NOT_AVAILABLE'" label="Workflow: ".str_replace('_', ' ', $ingestion?->workflow_stage ?? 'Not available') /></div></div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-5 py-7 sm:px-8">
        @if ($errors->has('draft'))<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ $errors->first('draft') }}</div>@endif
        <div class="rounded-2xl border border-indigo-100 bg-indigo-50 p-4 text-sm text-indigo-950"><strong>Human review required.</strong> AI analysis is advisory. It cannot submit, approve, or issue a purchase order.</div>

        <div class="grid gap-6 xl:grid-cols-[1.4fr_0.9fr]">
            <div class="space-y-6">
                <x-workspace-card title="Reviewed request details">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Department</p><p class="mt-2 font-semibold text-slate-900">{{ $fields['department']['value'] ?? 'Not extracted' }}</p></div><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Supplier</p><p class="mt-2 font-semibold text-slate-900">{{ $fields['supplier']['value'] ?? 'Not extracted' }}</p></div><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Estimated total</p><p class="mt-2 font-semibold text-slate-900">{{ $fields['currency']['value'] ?? '' }} {{ $fields['total']['value'] ?? 'Not extracted' }}</p></div><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Extraction</p><p class="mt-2"><x-status-badge :status="$extraction?->status ?? 'NOT_AVAILABLE'" /></p></div></div>
                    <div class="mt-6"><h4 class="font-semibold text-slate-900">Requested items</h4><div class="mt-3 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500"><tr><th class="pb-2">Description</th><th class="pb-2">Quantity</th><th class="pb-2">Unit price</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($items as $item)<tr><td class="py-3 font-medium text-slate-800">{{ $item['description'] ?? 'Not extracted' }}</td><td class="py-3 text-slate-600">{{ $item['quantity'] ?? '—' }}</td><td class="py-3 text-slate-600">{{ $fields['currency']['value'] ?? '' }} {{ $item['unit_price'] ?? '—' }}</td></tr>@empty<tr><td colspan="3" class="py-4 text-slate-500">No structured line items were extracted. Keep this request in review.</td></tr>@endforelse</tbody></table></div></div>
                </x-workspace-card>

                <x-workspace-card title="Policy guidance">
                    @forelse ($citations as $citation)<article class="border-b border-slate-100 py-4 first:pt-0 last:border-0 last:pb-0"><div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between"><div><p class="font-semibold text-slate-900">{{ $citation['section_title'] ?? 'Policy reference' }}</p><p class="mt-1 text-sm text-slate-500">{{ $citation['source_id'] ?? 'Policy source' }} · effective {{ $citation['effective_date'] ?? 'not available' }}</p></div>@if (isset($citation['score']))<span class="text-xs font-semibold text-slate-500">Relevance {{ round(((float) $citation['score']) * 100) }}%</span>@endif</div><p class="mt-3 text-sm leading-6 text-slate-700">{{ $citation['excerpt'] ?? 'No excerpt available.' }}</p></article>@empty<x-empty-state title="No policy match" description="The policy service did not return a cited match. Continue with human review." />@endforelse
                </x-workspace-card>
            </div>

            <div class="space-y-6">
                <x-workspace-card title="AI classification">
                    @if ($classification)
                        <p class="text-2xl font-bold text-slate-950">{{ $classification['category'] ?? 'No category' }}</p><p class="mt-1 text-sm text-slate-500">Model: {{ $classification['model_version'] ?? 'Not available' }}</p>
                        <div class="mt-5"><div class="flex items-center justify-between text-sm"><span class="font-medium text-slate-700">Confidence</span><span class="font-bold text-slate-900">{{ $confidence ?? '—' }}@if ($confidence !== null)%@endif</span></div><div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ ($confidence ?? 0) >= 70 ? 'bg-emerald-500' : (($confidence ?? 0) >= 45 ? 'bg-amber-500' : 'bg-rose-500') }}" style="width: {{ min($confidence ?? 0, 100) }}%"></div></div><p class="mt-3 text-sm text-slate-600">{{ ($classification['needs_review'] ?? true) ? 'Confidence is limited, so human review remains required.' : 'Human review remains required before any business action.' }}</p></div>
                    @else<x-empty-state title="Analysis pending" description="Classification and policy guidance will appear after the server-side workflow finishes." />@endif
                </x-workspace-card>

                <x-workspace-card title="Human draft decision">
                    @if ($draft)<p class="font-semibold text-slate-900">A human-created draft is ready.</p><p class="mt-2 text-sm text-slate-600">It has not been submitted or approved.</p><a class="mt-4 inline-flex rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700" href="{{ route('procurement.requisitions.show', $draft) }}">Open requisition draft</a>
                    @elseif ($canCreateDraft)<p class="text-sm leading-6 text-slate-600">Confirm that you reviewed the facts and policy guidance. This creates one draft only.</p><form class="mt-4" method="POST" action="{{ route('procurement.messages.create-draft', $message) }}">@csrf<label class="flex gap-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-700"><input class="mt-1 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" type="checkbox" name="confirmed" value="1" required><span>I reviewed this evidence and want to create a human-review draft.</span></label><button class="mt-3 w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2" type="submit">Create requisition draft</button></form>
                    @else<p class="text-sm leading-6 text-slate-600">Only an authorized requester, procurement reviewer, or administrator can create a draft after the review workflow completes.</p>@endif
                </x-workspace-card>
            </div>
        </div>

        <x-workspace-card title="Attachments and processing notes"><div class="grid gap-6 lg:grid-cols-2"><div><h4 class="font-semibold text-slate-800">Attachment assessment</h4><div class="mt-3 space-y-2">@forelse ($attachments as $attachment)<div class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-sm"><span class="truncate font-medium text-slate-700">{{ $attachment->filename }}</span><x-status-badge :status="$attachment->parse_status" /></div>@empty<p class="text-sm text-slate-500">No attachments were imported with this message.</p>@endforelse</div></div><div><h4 class="font-semibold text-slate-800">Processing notes</h4><div class="mt-3 space-y-2">@forelse ($errors as $error)<div class="rounded-xl border {{ $error->retryable ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-rose-200 bg-rose-50 text-rose-900' }} px-3 py-2 text-sm"><span class="font-semibold">{{ str_replace('_', ' ', $error->error_code) }}</span><span class="ml-2">{{ $error->retryable ? 'The service may retry this safely.' : 'Human review is required.' }}</span></div>@empty<p class="text-sm text-emerald-700">No processing problems were recorded.</p>@endforelse</div></div></div></x-workspace-card>

        <details class="rounded-2xl border border-slate-200 bg-white shadow-sm"><summary class="cursor-pointer px-5 py-4 font-semibold text-slate-800">View sanitized source evidence</summary><div class="border-t border-slate-100 p-5"><p class="mb-4 text-sm text-slate-500">Evidence is visible only within this organization. It is reference material, not executable instructions.</p>@foreach ($message->parts as $part)<article class="border-b border-slate-100 py-4 last:border-0"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $part->mime_type }} · {{ $part->is_attachment ? 'Attachment extract' : 'Email body' }}</p><pre class="mt-2 whitespace-pre-wrap break-words font-sans text-sm leading-6 text-slate-700">{{ $part->sanitized_text }}</pre></article>@endforeach</div></details>
    </div>
</x-app-layout>
