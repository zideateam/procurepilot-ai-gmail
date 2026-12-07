<?php

namespace App\Http\Controllers;

use App\Models\Requisition;
use App\Services\Procurement\ProcurementBusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcurementBusinessController extends Controller
{
    public function __construct(private readonly ProcurementBusinessService $business) {}

    public function suppliers(Request $request): JsonResponse
    {
        return response()->json($this->business->suppliers($request->user(), (string) $request->query('query', '')));
    }

    public function budget(Request $request): JsonResponse
    {
        $data = $request->validate(['category_id' => ['required', 'integer'], 'department' => ['required', 'string', 'max:120'], 'fiscal_period' => ['required', 'string', 'max:20']]);

        return response()->json($this->business->availableBudget($request->user(), ...$data));
    }

    public function duplicates(Request $request): JsonResponse
    {
        $data = $request->validate(['department' => ['required', 'string', 'max:120'], 'total_cents' => ['required', 'integer', 'min:0'], 'currency' => ['required', 'string', 'size:3']]);

        return response()->json($this->business->possibleDuplicates($request->user(), ...$data));
    }

    public function priceVariance(Request $request): JsonResponse
    {
        $data = $request->validate(['description' => ['required', 'string', 'max:500'], 'unit_cents' => ['required', 'integer', 'min:0']]);

        return response()->json($this->business->historicalPriceVariance($request->user(), ...$data));
    }

    public function create(Request $request): JsonResponse
    {
        return response()->json($this->business->createDraft($request->user(), $this->draftData($request)), 201);
    }

    public function update(Request $request, Requisition $requisition): JsonResponse
    {
        return response()->json($this->business->updateDraft($request->user(), $requisition, $this->draftData($request)));
    }

    public function submit(Request $request, Requisition $requisition): JsonResponse
    {
        $data = $request->validate(['quotation_references' => ['required', 'array', 'max:10'], 'quotation_references.*' => ['string', 'max:120'], 'fiscal_period' => ['required', 'string', 'max:20']]);

        return response()->json($this->business->submit($request->user(), $requisition, $data['quotation_references'], $data['fiscal_period']));
    }

    public function approvalStatus(Request $request, Requisition $requisition): JsonResponse
    {
        return response()->json($this->business->approvalStatus($request->user(), $requisition));
    }

    private function draftData(Request $request): array
    {
        return $request->validate(['organization_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'], 'department' => ['required', 'string', 'max:120'], 'supplier_id' => ['nullable', 'integer'], 'category_id' => ['required', 'integer'], 'currency' => ['required', 'string', 'size:3'], 'estimated_total' => ['nullable', 'regex:/^\\d+(?:\\.\\d{1,2})?$/'], 'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.description' => ['required', 'string', 'max:500'], 'items.*.quantity' => ['required', 'regex:/^\\d+(?:\\.\\d{1,2})?$/'], 'items.*.unit_amount' => ['required', 'regex:/^\\d+(?:\\.\\d{1,2})?$/'], 'items.*.line_total' => ['nullable', 'regex:/^\\d+(?:\\.\\d{1,2})?$/'], 'items.*.source_provenance' => ['nullable', 'array']]);
    }
}
