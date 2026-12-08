<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Frame;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\LabOrder;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Support\ReceiptImageHelper;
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

        $invoicesQuery = Invoice::with(['patient', 'items', 'payments.receiver', 'labOrder', 'creator', 'refundApprover'])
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
        $pendingBalanceCount = Invoice::where('payment_status', Invoice::STATUS_PARTIALLY_PAID)->count();

        return view('admin.billing', [
            'invoices' => $invoices,
            'methodFilter' => $methodFilter,
            'search' => $search,
            'todayStats' => [
                'paid_today_count' => $paidTodayCount,
                'reconciled_today_count' => $reconciledTodayCount,
                'unreconciled_count' => $unreconciledCount,
                'refunded_count' => $refundedCount,
                'pending_balance_count' => $pendingBalanceCount,
            ],
        ]);
    }

    public function printReceipt(Request $request, Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        $invoice->load(['patient', 'items', 'payments.receiver', 'creator', 'labOrder']);

        return view('admin.receipts.print', [
            'invoice' => $invoice,
            'autoprint' => $request->boolean('autoprint'),
        ]);
    }

    public function showGcashReceipt(Request $request, Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        if ($paymentId = $request->query('payment_id')) {
            $payment = $invoice->payments()->whereKey($paymentId)->first();
            if ($payment) {
                if (filled($payment->gcash_receipt_data)) {
                    $decoded = base64_decode((string) $payment->gcash_receipt_data, true);
                    if ($decoded !== false) {
                        return response($decoded, 200, [
                            'Content-Type' => $payment->gcash_receipt_mime ?: 'image/png',
                            'Cache-Control' => 'private, max-age=3600',
                        ]);
                    }
                }
                if ($response = $this->serveLocalReceiptPath($payment->gcash_receipt_path)) {
                    return $response;
                }
            }
        }

        if (filled($invoice->gcash_receipt_data)) {
            $decoded = base64_decode((string) $invoice->gcash_receipt_data, true);
            if ($decoded !== false) {
                return response($decoded, 200, [
                    'Content-Type' => $invoice->gcash_receipt_mime ?: 'image/png',
                    'Cache-Control' => 'private, max-age=3600',
                ]);
            }
        }

        if ($response = $this->serveLocalReceiptPath($invoice->gcash_receipt_path)) {
            return $response;
        }

        abort(404);
    }

    private function serveLocalReceiptPath(?string $path)
    {
        if (! $path) {
            return null;
        }

        if (extension_loaded('fileinfo')) {
            return Storage::disk('local')->exists($path)
                ? Storage::disk('local')->response($path)
                : null;
        }

        $fullPath = storage_path('app/private/' . ltrim($path, '/\\'));
        if (! is_file($fullPath)) {
            return null;
        }

        $bytes = @file_get_contents($fullPath);
        if ($bytes === false) {
            return null;
        }

        $info = @getimagesize($fullPath);
        $mime = is_array($info) && ! empty($info['mime']) ? $info['mime'] : 'image/png';

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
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

    public function collectBalance(Request $request, Invoice $invoice)
    {
        Gate::authorize('create', Invoice::class);

        if (! $invoice->isPartiallyPaid()) {
            return back()->withErrors(['balance' => "Invoice {$invoice->invoice_number} does not have an outstanding pickup balance."]);
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:cash,gcash'],
            'cash_tendered' => ['nullable', 'numeric', 'min:0'],
            'gcash_reference_number' => ['nullable', 'string', 'max:100', 'required_if:payment_method,gcash', 'regex:/^\d+$/'],
            'gcash_sender_name' => ['nullable', 'string', 'max:150'],
            'gcash_sender_number' => ['nullable', 'string', 'max:60'],
            'gcash_receipt' => ReceiptImageHelper::validationRules(),
            'mark_dispensed' => ['nullable', 'boolean'],
        ], [
            'gcash_reference_number.regex' => 'GCash Reference Number must contain numbers only.',
        ]);

        $balanceDue = $invoice->remainingBalance();
        $method = $validated['payment_method'];
        $cashTendered = null;
        $cashChange = null;
        $gcashReceiptPath = null;
        $gcashReceiptData = null;
        $gcashReceiptMime = null;

        if ($method === Invoice::METHOD_CASH) {
            $cashTendered = isset($validated['cash_tendered']) && $validated['cash_tendered'] !== ''
                ? round((float) $validated['cash_tendered'], 2)
                : $balanceDue;

            if ($cashTendered < $balanceDue) {
                return back()
                    ->withInput()
                    ->withErrors(['cash_tendered' => 'Cash tendered (₱' . number_format($cashTendered, 2) . ') cannot be less than remaining pickup balance (₱' . number_format($balanceDue, 2) . ').']);
            }
            $cashChange = round($cashTendered - $balanceDue, 2);
        }

        if ($method === Invoice::METHOD_GCASH && $request->hasFile('gcash_receipt')) {
            $storedReceipt = ReceiptImageHelper::store($request->file('gcash_receipt'));
            $gcashReceiptPath = $storedReceipt['path'] ?: null;
            $gcashReceiptData = $storedReceipt['data'];
            $gcashReceiptMime = $storedReceipt['mime'];
        }

        DB::transaction(function () use ($request, $invoice, $validated, $balanceDue, $method, $cashTendered, $cashChange, $gcashReceiptPath, $gcashReceiptData, $gcashReceiptMime): void {
            $gcashRef = $method === Invoice::METHOD_GCASH ? trim((string) ($validated['gcash_reference_number'] ?? '')) : null;

            InvoicePayment::create([
                'invoice_id' => $invoice->id,
                'installment_type' => InvoicePayment::TYPE_BALANCE_SETTLEMENT,
                'amount' => $balanceDue,
                'payment_method' => $method,
                'cash_tendered' => $cashTendered,
                'cash_change' => $cashChange,
                'gcash_reference_number' => $gcashRef,
                'gcash_sender_name' => $validated['gcash_sender_name'] ?? null,
                'gcash_sender_number' => $validated['gcash_sender_number'] ?? null,
                'gcash_amount' => $method === Invoice::METHOD_GCASH ? $balanceDue : null,
                'gcash_paid_at' => $method === Invoice::METHOD_GCASH ? now()->format('M d, Y g:i A') : null,
                'gcash_receipt_path' => $gcashReceiptPath,
                'gcash_receipt_data' => $gcashReceiptData,
                'gcash_receipt_mime' => $gcashReceiptMime,
                'received_by' => $request->user()->id,
                'paid_at' => now(),
            ]);

            $invoice->update([
                'total_paid' => $invoice->patient_payable_amount,
                'balance_due' => 0.00,
                'payment_status' => Invoice::STATUS_PAID,
                'payment_method' => $method,
                'cash_tendered' => $cashTendered,
                'cash_change' => $cashChange,
                'gcash_reference_number' => $gcashRef ?: $invoice->gcash_reference_number,
                'gcash_sender_name' => $validated['gcash_sender_name'] ?? $invoice->gcash_sender_name,
                'gcash_sender_number' => $validated['gcash_sender_number'] ?? $invoice->gcash_sender_number,
                'gcash_receipt_path' => $gcashReceiptPath ?: $invoice->gcash_receipt_path,
                'gcash_receipt_data' => $gcashReceiptData ?: $invoice->gcash_receipt_data,
                'gcash_receipt_mime' => $gcashReceiptMime ?: $invoice->gcash_receipt_mime,
            ]);

            if (! empty($validated['mark_dispensed']) && $invoice->labOrder && $invoice->labOrder->status !== LabOrder::STATUS_CANCELLED) {
                $invoice->labOrder->update([
                    'status' => LabOrder::STATUS_DISPENSED,
                    'completed_at' => now(),
                ]);
                AuditLog::record($request->user(), 'lab_order.dispensed_at_balance_settlement', $invoice->labOrder);
            }

            AuditLog::record($request->user(), 'invoice.balance_settled:' . $invoice->invoice_number, $invoice);
        });

        return back()
            ->with('success', "Remaining balance of ₱" . number_format($balanceDue, 2) . " collected for invoice {$invoice->invoice_number}. Invoice is now Paid in Full.")
            ->with('receipt_url', route('admin.billing.receipt', ['invoice' => $invoice, 'autoprint' => 1]))
            ->with('receipt_invoice_number', $invoice->invoice_number);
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
                'balance_due' => 0.00,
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
