<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Frame;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class BillingController extends Controller
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Invoice::class);

        $today = now()->toDateString();
        $methodFilter = trim((string) $request->query('payment_method', ''));
        $search = trim((string) $request->query('q', ''));

        $invoicesQuery = Invoice::with(['patient', 'items', 'creator', 'refundApprover'])
            ->latest('created_at');

        if (in_array($methodFilter, [Invoice::METHOD_CASH, Invoice::METHOD_GCASH], true)) {
            $invoicesQuery->where('payment_method', $methodFilter);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $invoicesQuery->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(invoice_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(gcash_reference_number, '')) LIKE ?", [$pattern])
                    ->orWhereHas('patient', function ($pq) use ($pattern): void {
                        $pq->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$pattern]);
                    });
            });
        }

        $invoices = $invoicesQuery->paginate(12, ['*'], 'invoices')->withQueryString();

        // Operational invoice counts (non-revenue)
        $paidTodayCount = Invoice::whereDate('created_at', $today)
            ->where('payment_status', Invoice::STATUS_PAID)
            ->count();
        $reconciledTodayCount = Invoice::whereDate('reconciled_at', $today)->count();
        $unreconciledCount = Invoice::whereNull('reconciled_at')
            ->where('payment_status', Invoice::STATUS_PAID)
            ->count();
        $refundedCount = Invoice::where('payment_status', Invoice::STATUS_REFUNDED)->count();

        return view('admin.billing', [
            'invoices' => $invoices,
            'methodFilter' => $methodFilter,
            'search' => $search,
            'todayStats' => [
                'paid_today_count' => $paidTodayCount,
                'reconciled_today_count' => $reconciledTodayCount,
                'unreconciled_count' => $unreconciledCount,
                'refunded_count' => $refundedCount,
            ],
        ]);
    }

    public function showGcashReceipt(Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        abort_unless($invoice->gcash_receipt_path && Storage::disk('local')->exists($invoice->gcash_receipt_path), 404);

        return Storage::disk('local')->response($invoice->gcash_receipt_path);
    }

    public function reconcileDaily(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        $count = Invoice::whereNull('reconciled_at')
            ->where('payment_status', Invoice::STATUS_PAID)
            ->update(['reconciled_at' => now()]);

        AuditLog::record($request->user(), 'billing.daily_reconciliation:' . $count, $request->user());

        return back()->with('success', "End-of-day reconciliation complete. {$count} paid transactions balanced and closed.");
    }

    public function approveRefund(Request $request, Invoice $invoice)
    {
        Gate::authorize('approveRefund', Invoice::class);

        $validated = $request->validate([
            'refund_reason' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $invoice, $validated) {
            $invoice->update([
                'payment_status' => Invoice::STATUS_REFUNDED,
                'refund_reason' => $validated['refund_reason'],
                'refund_approved_by' => $request->user()->id,
            ]);

            // Restock any physical frame or retail inventory items from this invoice
            foreach ($invoice->items as $item) {
                if ($item->item_type === 'frame' && $item->item_id) {
                    $frame = Frame::find($item->item_id);
                    if ($frame) {
                        $this->inventoryService->recordMovement($frame, $request->user(), [
                            'movement_type' => StockMovement::TYPE_RETURN,
                            'quantity_delta' => (int) $item->quantity,
                            'reason_code' => 'refund_restock',
                            'notes' => "Refund restock for {$invoice->invoice_number}",
                            'reference' => $invoice,
                            'approver' => $request->user(),
                        ]);
                    }
                } elseif ($item->item_type === 'inventory_item' && $item->item_id) {
                    $invItem = InventoryItem::find($item->item_id);
                    if ($invItem) {
                        $this->inventoryService->recordMovement($invItem, $request->user(), [
                            'movement_type' => StockMovement::TYPE_RETURN,
                            'quantity_delta' => (int) $item->quantity,
                            'reason_code' => 'refund_restock',
                            'notes' => "Refund restock for {$invoice->invoice_number}",
                            'reference' => $invoice,
                            'approver' => $request->user(),
                        ]);
                    }
                }
            }

            AuditLog::record($request->user(), 'invoice.refund_approved:' . $invoice->invoice_number, $invoice);
        });

        return back()->with('success', "Refund of ₱" . number_format($invoice->patient_payable_amount, 2) . " approved for invoice {$invoice->invoice_number}.");
    }
}
