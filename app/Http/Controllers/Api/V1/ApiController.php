<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');
        $workspace = $request->attributes->get('api_workspace');

        return response()->json([
            'data' => [
                'workspace' => [
                    'id' => $workspace->id,
                    'name' => $workspace->name,
                    'currency' => $workspace->currency,
                ],
                'user' => [
                    'id' => $token->user?->id,
                    'name' => $token->user?->name,
                    'email' => $token->user?->email,
                ],
                'token' => [
                    'name' => $token->name,
                    'abilities' => $token->abilities,
                ],
            ],
        ]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $workspace = $request->attributes->get('api_workspace');
        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));

        $paginator = Invoice::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->when($request->filled('status'), fn ($query) => $query->where('status', (string) $request->input('status')))
            ->with(['client' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'name')])
            ->latest('id')
            ->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
                'status' => $invoice->status,
                'total' => $invoice->total,
                'amount_paid' => $invoice->amount_paid,
                'balance_due' => $invoice->balance_due,
                'currency' => $invoice->currency,
                'issue_date' => $invoice->issue_date,
                'due_date' => $invoice->due_date,
                'client' => $invoice->client?->name,
            ])->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
