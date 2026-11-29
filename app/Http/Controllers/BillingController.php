<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Frame;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BillingController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Invoice::class);

        $today = now()->toDateString();

        $invoices = Invoice::with(['patient', 'items', 'creator', 'refundApprover'])
            ->latest('created_at')
            ->paginate(12, ['*'], 'invoices');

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
            'todayStats' => [
                'paid_today_count' => $paidTodayCount,
                'reconciled_today_count' => $reconciledTodayCount,
                'unreconciled_count' => $unreconciledCount,
                'refunded_count' => $refundedCount,
            ],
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

            // Restock any physical frame items from this invoice
            foreach ($invoice->items as $item) {
                if ($item->item_type === 'frame' && $item->item_id) {
                    Frame::where('id', $item->item_id)->increment('stock_quantity', $item->quantity);
                }
            }

            AuditLog::record($request->user(), 'invoice.refund_approved:' . $invoice->invoice_number, $invoice);
        });

        return back()->with('success', "Refund of ₱" . number_format($invoice->patient_payable_amount, 2) . " approved for invoice {$invoice->invoice_number}.");
    }
}
