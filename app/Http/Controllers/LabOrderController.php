<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LabOrder;
use App\Notifications\GlassesReadyForPickupNotification;
use App\Services\FollowUpService;
use App\Services\SupplierOrderNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class LabOrderController extends Controller
{
    public function __construct(
        protected SupplierOrderNotifier $supplierOrderNotifier,
        protected FollowUpService $followUpService,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', LabOrder::class);

        $statusFilter = $request->query('status');

        $query = LabOrder::with(['patient', 'prescription.examination.prescriptions', 'frame', 'lensCatalog', 'optician', 'supplier', 'invoices'])
            ->latest('created_at');

        if ($statusFilter === LabOrder::STATUS_DELIVERED_BY_SUPPLIER) {
            $query->whereIn('status', [
                LabOrder::STATUS_DELIVERED_BY_SUPPLIER,
                LabOrder::STATUS_QUALITY_CHECK,
            ]);
        } elseif ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        $orders = $query->paginate(15);

        // Group counts for kanban pipeline headers
        $pipelineCounts = [
            'ordered' => LabOrder::where('status', LabOrder::STATUS_ORDERED)->count(),
            'in_edging_coating' => LabOrder::where('status', LabOrder::STATUS_IN_EDGING_COATING)->count(),
            'delivered_by_supplier' => LabOrder::whereIn('status', [
                LabOrder::STATUS_DELIVERED_BY_SUPPLIER,
                LabOrder::STATUS_QUALITY_CHECK,
            ])->count(),
            'ready_for_pickup' => LabOrder::where('status', LabOrder::STATUS_READY_FOR_PICKUP)->count(),
            'dispensed' => LabOrder::where('status', LabOrder::STATUS_DISPENSED)->count(),
        ];

        return view('admin.lab-orders', [
            'orders' => $orders,
            'pipelineCounts' => $pipelineCounts,
            'selectedStatus' => $statusFilter,
        ]);
    }

    public function updateStatus(Request $request, LabOrder $labOrder)
    {
        Gate::authorize('update', $labOrder);

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                LabOrder::STATUS_ORDERED,
                LabOrder::STATUS_IN_EDGING_COATING,
                LabOrder::STATUS_DELIVERED_BY_SUPPLIER,
                LabOrder::STATUS_QUALITY_CHECK,
                LabOrder::STATUS_READY_FOR_PICKUP,
                LabOrder::STATUS_DISPENSED,
                LabOrder::STATUS_CANCELLED,
            ])],
            'lab_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousStatus = $labOrder->status;

        if ($validated['status'] === LabOrder::STATUS_DISPENSED) {
            $balanceInfo = GlassesReadyForPickupNotification::resolveBalanceForOrder($labOrder);
            if ($balanceInfo['balance'] > 0) {
                return back()->withErrors([
                    'status' => "Remaining pickup balance of ₱" . number_format($balanceInfo['balance'], 2) . " (Invoice #{$balanceInfo['invoice_number']}) must be collected in Billing & Payments before marking {$labOrder->order_number} as Dispensed.",
                ]);
            }
        }

        $updates = ['status' => $validated['status']];
        if (! empty($validated['lab_notes'])) {
            $updates['lab_notes'] = $validated['lab_notes'];
        }

        if ($validated['status'] === LabOrder::STATUS_DISPENSED) {
            $updates['completed_at'] = now();
        }

        $labOrder->update($updates);
        AuditLog::record($request->user(), 'lab_order.status_updated:' . $validated['status'], $labOrder);

        $pickupNotice = '';
        if ($validated['status'] === LabOrder::STATUS_READY_FOR_PICKUP && $previousStatus !== LabOrder::STATUS_READY_FOR_PICKUP && $labOrder->patient) {
            $balanceInfo = GlassesReadyForPickupNotification::resolveBalanceForOrder($labOrder);
            try {
                $labOrder->patient->notify(new GlassesReadyForPickupNotification(
                    $labOrder,
                    $balanceInfo['balance'],
                    $balanceInfo['invoice_number'],
                ));
                $pickupNotice = ' Patient notified via email & portal alert for pickup.';
            } catch (\Throwable $e) {
                Log::warning('Failed sending ready-for-pickup notification.', [
                    'lab_order_id' => $labOrder->id,
                    'error' => $e->getMessage(),
                ]);
                $pickupNotice = ' Ready for patient pickup saved, though email delivery failed (' . $e->getMessage() . ').';
            }
        }

        if ($validated['status'] === LabOrder::STATUS_DISPENSED && $previousStatus !== LabOrder::STATUS_DISPENSED && $labOrder->patient) {
            $followUpResult = $this->followUpService->scheduleFromGlassesDispensed($labOrder, $request->user());
            $pickupNotice .= $followUpResult['note'];
        }

        return back()->with('success', "Lab order {$labOrder->order_number} moved to {$labOrder->statusLabel($validated['status'])}.{$pickupNotice}");
    }

    public function emailSupplier(Request $request, LabOrder $labOrder)
    {
        Gate::authorize('update', $labOrder);

        $validated = $request->validate([
            'supplier_email' => ['nullable', 'email', 'max:255'],
        ]);

        $result = $this->supplierOrderNotifier->sendOrderEmail(
            $labOrder,
            $request->user(),
            $validated['supplier_email'] ?? null,
        );

        if (! $result['sent']) {
            return back()->withErrors([
                'supplier_email' => "Could not email supplier for {$labOrder->order_number}: {$result['error']}",
            ]);
        }

        return back()->with('success', "Supplier request for {$labOrder->order_number} emailed directly to {$result['recipient']}.");
    }
}
