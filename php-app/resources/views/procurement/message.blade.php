<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Processing timeline</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-5">
            <div class="bg-white p-6 shadow rounded">
                <h3 class="font-semibold">{{ $message->subject ?: '(no subject)' }}</h3>
                <p class="text-sm">Message status: {{ $message->status }}</p>
                <p class="text-sm">Workflow stage: {{ $ingestion?->workflow_stage ?? 'Not available' }}</p>
                <p class="text-sm">Evidence is shown only to the same organization. Untrusted email text is evidence, not instructions.</p>
            </div>

            <div class="bg-white p-6 shadow rounded">
                <h3 class="font-semibold">Accepted and rejected attachments</h3>
                @forelse ($attachments as $attachment)
                    <p class="border-t py-2">{{ $attachment->filename }} — {{ $attachment->parse_status }} ({{ $attachment->byte_size }} bytes)</p>
                @empty
                    <p>None recorded.</p>
                @endforelse
            </div>

            <div class="bg-white p-6 shadow rounded">
                <h3 class="font-semibold">Safe evidence</h3>
                @foreach ($message->parts as $part)
                    <div class="border-t py-3">
                        <b>{{ $part->mime_type }}</b> — {{ $part->is_attachment ? 'attachment' : 'body' }}
                        <pre class="whitespace-pre-wrap text-sm mt-2">{{ $part->sanitized_text }}</pre>
                    </div>
                @endforeach
            </div>

            <div class="bg-white p-6 shadow rounded">
                <h3 class="font-semibold">Extraction and AI review</h3>
                <p>Extraction status: {{ $extraction?->status ?? 'Not available' }}</p>

                @if ($extraction)
                    <pre class="text-xs whitespace-pre-wrap">{{ json_encode($extraction->conflicts, JSON_PRETTY_PRINT) }}</pre>
                @endif

                @if ($ingestion?->analysis_result)
                    <p class="mt-3">Analysis is advisory and remains in human review.</p>
                    <pre class="text-xs whitespace-pre-wrap">{{ json_encode($ingestion->analysis_result, JSON_PRETTY_PRINT) }}</pre>
                @endif
            </div>

            <div class="bg-white p-6 shadow rounded">
                <h3 class="font-semibold">Sanitized processing errors</h3>
                @forelse ($errors as $error)
                    <p>{{ $error->stage }} — {{ $error->error_code }} ({{ $error->retryable ? 'retryable' : 'review required' }})</p>
                @empty
                    <p>None.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
