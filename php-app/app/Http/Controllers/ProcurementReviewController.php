<?php

namespace App\Http\Controllers;

use App\Models\ApprovalStep;
use App\Models\AuditEvent;
use App\Models\ExtractionResult;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\GmailSyncRun;
use App\Models\IngestionJob;
use App\Models\ProcessingError;
use App\Models\Requisition;
use App\Services\Procurement\BusinessRuleViolation;
use App\Services\Procurement\ProcurementBusinessService;
use App\Services\Procurement\ReviewedEmailDraftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProcurementReviewController extends Controller
{
    public function __construct(
        private readonly ReviewedEmailDraftService $reviewedDrafts,
        private readonly ProcurementBusinessService $procurement,
    ) {}

    public function dashboard(Request $request): View
    {
        $organizationId = $request->user()->organization_id;
        abort_unless($organizationId, 403, 'An organization is required before procurement records can be viewed.');
        $connection = GmailConnection::where('organization_id', $organizationId)->first();
        $tenantMessages = GmailMessage::whereHas('connection', fn ($query) => $query->where('organization_id', $organizationId));
        $reviewStages = ['DRAFT_OR_REVIEW', 'NEEDS_REVIEW', 'RENDER_RETRYABLE', 'EXTRACTION_REVIEW'];

        return view('procurement.dashboard', [
            'connection' => $connection,
            'lastSync' => $connection ? GmailSyncRun::where('gmail_connection_id', $connection->id)->latest()->first() : null,
            'messages' => (clone $tenantMessages)->latest()->limit(8)->get(),
            'messageCount' => $tenantMessages->count(),
            'reviewMessageCount' => IngestionJob::whereHas('message.connection', fn ($query) => $query->where('organization_id', $organizationId))->whereIn('workflow_stage', $reviewStages)->count(),
            'draftCount' => Requisition::forOrganization($organizationId)->where('status', 'DRAFT')->count(),
            'pendingApprovalCount' => ApprovalStep::where('status', 'PENDING')->whereHas('requisition', fn ($query) => $query->where('organization_id', $organizationId))->count(),
            'reviewCount' => Requisition::forOrganization($organizationId)->where('human_review_required', true)->count(),
        ]);
    }

    public function inbox(Request $request): View
    {
        return view('procurement.inbox', ['messages' => GmailMessage::whereHas('connection', fn ($query) => $query->where('organization_id', $request->user()->organization_id))->latest()->paginate(25)]);
    }

    public function message(Request $request, GmailMessage $message): View
    {
        $this->assertMessageTenant($request, $message);

        return view('procurement.message', [
            'message' => $message->load('parts'),
            'extraction' => ExtractionResult::where('gmail_message_id', $message->id)->first(),
            'ingestion' => IngestionJob::where('gmail_message_id', $message->id)->first(),
            'attachments' => $message->attachments()->orderBy('id')->get(),
            'errors' => ProcessingError::where('gmail_message_id', $message->id)->latest()->get(),
            'draft' => Requisition::where('gmail_message_id', $message->id)->first(),
            'canCreateDraft' => $this->canCreateDraft($request, $message),
            'analysis' => $this->analysisFor($message),
        ]);
    }

    public function createDraftFromReview(Request $request, GmailMessage $message): RedirectResponse
    {
        $this->assertMessageTenant($request, $message);
        $this->requireRole($request, ['requester', 'procurement_reviewer', 'administrator']);
        $request->validate(['confirmed' => ['accepted']]);

        try {
            $requisition = $this->reviewedDrafts->create($request->user(), $message);
        } catch (BusinessRuleViolation $exception) {
            return back()->withErrors(['draft' => 'Draft was not created: '.$exception->getMessage()]);
        }

        return redirect()->route('procurement.requisitions.show', $requisition)->with('status', 'Human-confirmed draft created. It has not been submitted or approved.');
    }

    public function requisition(Request $request, Requisition $requisition): View
    {
        abort_unless($requisition->organization_id === $request->user()->organization_id, 404);

        return view('procurement.requisition', [
            'requisition' => $requisition->load('lineItems', 'approvalSteps'),
            'canSubmit' => $requisition->status === 'DRAFT'
                && collect(['requester', 'procurement_reviewer', 'administrator'])->contains(fn ($role) => $request->user()->hasRole($role)),
            'requiredQuotationCount' => $this->requiredQuotationCount($requisition),
        ]);
    }

    public function submitDraft(Request $request, Requisition $requisition): RedirectResponse
    {
        abort_unless($requisition->organization_id === $request->user()->organization_id, 404);
        $this->requireRole($request, ['requester', 'procurement_reviewer', 'administrator']);
        $data = $request->validate([
            'fiscal_period' => ['required', 'string', 'max:20'],
            'quotation_references' => ['required', 'array', 'max:10'],
            'quotation_references.*' => ['nullable', 'string', 'max:120'],
        ]);
        $references = collect($data['quotation_references'])
            ->map(fn ($reference) => trim((string) $reference))
            ->filter()
            ->values()
            ->all();

        try {
            $this->procurement->submit($request->user(), $requisition, $references, $data['fiscal_period']);
        } catch (BusinessRuleViolation $exception) {
            return back()->withErrors(['submission' => $exception->getMessage()]);
        }

        return redirect()->route('procurement.requisitions.show', $requisition)
            ->with('status', 'Draft submitted for human approval. No purchase order was issued.');
    }

    public function requisitions(Request $request): View
    {
        return view('procurement.requisitions', [
            'requisitions' => Requisition::forOrganization($request->user()->organization_id)->latest()->paginate(20),
        ]);
    }

    public function approvalInbox(Request $request): View
    {
        $this->requireRole($request, ['finance_approver', 'administrator']);

        return view('procurement.approvals', ['steps' => ApprovalStep::where('status', 'PENDING')->whereHas('requisition', fn ($query) => $query->where('organization_id', $request->user()->organization_id))->with('requisition')->get()]);
    }

    public function decide(Request $request, ApprovalStep $step): RedirectResponse
    {
        $this->requireRole($request, ['finance_approver', 'administrator']);
        abort_unless($step->requisition->organization_id === $request->user()->organization_id && $step->status === 'PENDING', 404);
        $data = $request->validate(['decision' => ['required', 'in:APPROVED,REJECTED'], 'note' => ['nullable', 'string', 'max:1000']]);
        $step->update(['status' => $data['decision'], 'approver_user_id' => $request->user()->id, 'decision_note' => $data['note'] ?? null, 'decided_at' => now()]);
        $step->requisition->update(['status' => $data['decision'] === 'APPROVED' ? 'APPROVED' : 'REJECTED', 'human_review_required' => false]);
        AuditEvent::create(['organization_id' => $request->user()->organization_id, 'actor_user_id' => $request->user()->id, 'event_type' => 'requisition.human_'.$data['decision'], 'auditable_type' => Requisition::class, 'auditable_id' => $step->requisition_id, 'metadata' => ['step_id' => $step->id], 'occurred_at' => now()]);

        return redirect()->route('procurement.approvals')->with('status', 'Human decision recorded. No purchase order was issued.');
    }

    private function assertMessageTenant(Request $request, GmailMessage $message): void
    {
        abort_unless($message->connection->organization_id === $request->user()->organization_id, 404);
    }

    private function requireRole(Request $request, array $roles): void
    {
        abort_unless(collect($roles)->contains(fn ($role) => $request->user()->hasRole($role)), 403);
    }

    private function canCreateDraft(Request $request, GmailMessage $message): bool
    {
        $ingestion = IngestionJob::where('gmail_message_id', $message->id)->first();

        return $ingestion?->workflow_stage === 'DRAFT_OR_REVIEW'
            && Requisition::where('gmail_message_id', $message->id)->doesntExist()
            && collect(['requester', 'procurement_reviewer', 'administrator'])->contains(fn ($role) => $request->user()->hasRole($role));
    }

    private function requiredQuotationCount(Requisition $requisition): int
    {
        $totalCents = (int) round(((float) $requisition->estimated_total) * 100);

        return $totalCents > 30000000 ? 3 : ($totalCents >= 5000000 ? 2 : 0);
    }

    /** @return array<string, mixed> */
    private function analysisFor(GmailMessage $message): array
    {
        $analysis = IngestionJob::where('gmail_message_id', $message->id)->first()?->analysis_result;

        return is_array($analysis) ? $analysis : [];
    }
}
