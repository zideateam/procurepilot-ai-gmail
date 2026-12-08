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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProcurementReviewController extends Controller
{
    public function dashboard(Request $request): View
    {
        $organizationId = $request->user()->organization_id;
        abort_unless($organizationId, 403, 'An organization is required before procurement records can be viewed.');
        $connection = GmailConnection::where('organization_id', $organizationId)->first();

        return view('procurement.dashboard', [
            'connection' => $connection,
            'lastSync' => $connection ? GmailSyncRun::where('gmail_connection_id', $connection->id)->latest()->first() : null,
            'messages' => GmailMessage::whereHas('connection', fn ($query) => $query->where('organization_id', $organizationId))->latest()->limit(8)->get(),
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
        ]);
    }

    public function requisition(Request $request, Requisition $requisition): View
    {
        abort_unless($requisition->organization_id === $request->user()->organization_id, 404);

        return view('procurement.requisition', ['requisition' => $requisition->load('lineItems', 'approvalSteps')]);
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
}
