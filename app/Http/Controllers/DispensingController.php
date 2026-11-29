<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Frame;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LabOrder;
use App\Models\LensCatalog;
use App\Models\QueueTicket;
use App\Models\StockMovement;
use App\Models\User;
use App\Policies\InventoryPolicy;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class DispensingController extends Controller
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Invoice::class);

        $selectedPatientId = $request->query('patient_id');
        $selectedPatient = $selectedPatientId ? User::with('prescriptions')->find($selectedPatientId) : null;

        $patients = User::where('role', User::ROLE_PATIENT)->orderBy('name')->get(['id', 'name', 'email', 'phone']);
        $frames = Frame::where('is_active', true)->orderBy('brand')->orderBy('model_name')->get();
        $lenses = LensCatalog::where('is_active', true)->orderBy('price')->get();
        $retailItems = InventoryItem::where('is_active', true)->orderBy('category')->orderBy('name')->get();

        $activePrescriptions = $selectedPatient
            ? $selectedPatient->prescriptions()->latest('issued_at')->take(4)->get()
            : collect();

        $recentInvoices = Invoice::with(['patient', 'items', 'labOrder'])
            ->latest('created_at')
            ->paginate(10);

        return view('admin.dispensing', [
            'selectedPatient' => $selectedPatient,
            'patients' => $patients,
            'frames' => $frames,
            'lenses' => $lenses,
            'retailItems' => $retailItems,
            'activePrescriptions' => $activePrescriptions,
            'recentInvoices' => $recentInvoices,
        ]);
    }

    public function storeFrame(Request $request)
    {
        Gate::authorize('manageCatalog', Frame::class);

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:60', 'unique:frames,sku'],
            'brand' => ['required', 'string', 'max:100'],
            'model_name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'in:spectacle,sunglasses,reading,kids'],
            'shape' => ['required', 'string', 'max:50'],
            'material' => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'max:50'],
            'gender' => ['required', 'string', 'in:unisex,mens,womens,kids'],
            'eye_size' => ['required', 'integer', 'min:30', 'max:75'],
            'bridge_size' => ['required', 'integer', 'min:10', 'max:35'],
            'temple_length' => ['required', 'integer', 'min:100', 'max:170'],
            'retail_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'reorder_threshold' => ['required', 'integer', 'min:1'],
            'supplier_name' => ['nullable', 'string', 'max:120'],
            'is_consignment' => ['nullable', 'boolean'],
        ]);

        $initialStock = (int) $validated['stock_quantity'];
        $validated['stock_quantity'] = 0;
        $validated['reserved_quantity'] = 0;
        $validated['is_consignment'] = (bool) ($validated['is_consignment'] ?? false);

        $frame = DB::transaction(function () use ($request, $validated, $initialStock): Frame {
            $frame = Frame::create($validated);
            AuditLog::record($request->user(), 'frame.created', $frame);

            if ($initialStock > 0) {
                $this->inventoryService->recordMovement($frame, $request->user(), [
                    'movement_type' => StockMovement::TYPE_OPENING,
                    'quantity_delta' => $initialStock,
                    'reason_code' => 'opening_balance',
                    'notes' => 'Registered via Dispensing quick form',
                    'approver' => $request->user(),
                ]);
            }

            return $frame->fresh();
        });

        return back()->with('success', "Frame '{$frame->brand} {$frame->model_name}' (SKU: {$frame->sku}) added to inventory.");
    }

    public function adjustStock(Request $request, Frame $frame)
    {
        Gate::authorize('manage', Frame::class);

        $validated = $request->validate([
            'adjustment' => ['required', 'integer', 'not_in:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $delta = (int) $validated['adjustment'];
        if (($delta < 0 || abs($delta) > InventoryPolicy::RECEPTIONIST_ADJUSTMENT_LIMIT)
            && ! $request->user()->can('approveAdjustment', $frame)) {
            return back()->withErrors([
                'adjustment' => 'Negative or large stock adjustments require Administrator approval in the Inventory module.',
            ]);
        }

        $movements = $this->inventoryService->recordMovement($frame, $request->user(), [
            'movement_type' => $delta > 0 ? StockMovement::TYPE_RECEIVE : StockMovement::TYPE_ADJUSTMENT,
            'quantity_delta' => $delta,
            'reason_code' => $delta > 0 ? 'po_receive' : 'cycle_count',
            'notes' => $validated['reason'] ?? 'Quick adjustment from Dispensing view',
            'approver' => $request->user()->isAdmin() ? $request->user() : null,
        ]);

        $newQty = $movements[0]->balance_after ?? $frame->fresh()->stock_quantity;

        return back()->with('success', "Stock updated for {$frame->model_name}: {$newQty} units currently on hand.");
    }

    public function checkout(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:users,id'],
            'prescription_id' => ['nullable', 'exists:prescriptions,id'],
            'frame_id' => ['nullable', 'exists:frames,id', 'required_without:inventory_item_id'],
            'lens_catalog_id' => ['nullable', 'exists:lens_catalogs,id', 'required_with:frame_id'],
            'inventory_item_id' => ['nullable', 'exists:inventory_items,id', 'required_without:frame_id'],
            'inventory_item_qty' => ['nullable', 'integer', 'min:1', 'max:50'],
            'payment_method' => ['required', 'string', 'in:card,online,split'],
            'send_to_lab' => ['nullable', 'boolean'],
            'lab_vendor' => ['nullable', 'string', 'max:120'],
            'lab_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $patient = User::findOrFail($validated['patient_id']);
        $frame = ! empty($validated['frame_id']) ? Frame::findOrFail($validated['frame_id']) : null;
        $lens = ! empty($validated['lens_catalog_id']) ? LensCatalog::findOrFail($validated['lens_catalog_id']) : null;
        $retailItem = ! empty($validated['inventory_item_id']) ? InventoryItem::findOrFail($validated['inventory_item_id']) : null;
        $retailQty = (int) ($validated['inventory_item_qty'] ?? 1);

        $subtotal = ($frame ? (float) $frame->retail_price : 0.0)
            + ($lens ? (float) $lens->price : 0.0)
            + ($retailItem ? (float) $retailItem->retail_price * $retailQty : 0.0);

        $invoice = DB::transaction(function () use ($request, $validated, $patient, $frame, $lens, $retailItem, $retailQty, $subtotal) {
            $invoiceNumber = 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            $inv = Invoice::create([
                'invoice_number' => $invoiceNumber,
                'patient_id' => $patient->id,
                'subtotal' => $subtotal,
                'discount_amount' => 0.00,
                'patient_payable_amount' => $subtotal,
                'total_paid' => $subtotal,
                'payment_method' => $validated['payment_method'],
                'payment_status' => Invoice::STATUS_PAID,
                'created_by' => $request->user()->id,
            ]);

            if ($frame) {
                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    'item_type' => 'frame',
                    'item_id' => $frame->id,
                    'description' => "Frame: {$frame->brand} {$frame->model_name} ({$frame->sku})",
                    'quantity' => 1,
                    'unit_price' => $frame->retail_price,
                    'line_total' => $frame->retail_price,
                ]);

                $this->inventoryService->recordMovement($frame, $request->user(), [
                    'movement_type' => StockMovement::TYPE_SALE,
                    'quantity_delta' => -1,
                    'reason_code' => 'pos_sale',
                    'notes' => "Dispensed on {$inv->invoice_number}",
                    'reference' => $inv,
                ]);
            }

            if ($lens) {
                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    'item_type' => 'lens',
                    'item_id' => $lens->id,
                    'description' => "Lens: {$lens->name} ({$lens->coating})",
                    'quantity' => 1,
                    'unit_price' => $lens->price,
                    'line_total' => $lens->price,
                ]);
            }

            if ($retailItem) {
                $lineTotal = (float) $retailItem->retail_price * $retailQty;
                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    'item_type' => 'inventory_item',
                    'item_id' => $retailItem->id,
                    'description' => "{$retailItem->name} ({$retailItem->sku})",
                    'quantity' => $retailQty,
                    'unit_price' => $retailItem->retail_price,
                    'line_total' => $lineTotal,
                ]);

                $this->inventoryService->recordMovement($retailItem, $request->user(), [
                    'movement_type' => StockMovement::TYPE_SALE,
                    'quantity_delta' => -$retailQty,
                    'reason_code' => 'pos_sale',
                    'notes' => "Retail sale on {$inv->invoice_number}",
                    'reference' => $inv,
                ]);
            }

            if ($frame && $lens && ! empty($validated['send_to_lab'])) {
                $labOrderNumber = 'LAB-' . date('Ymd') . '-' . strtoupper(Str::random(4));
                $labOrder = LabOrder::create([
                    'order_number' => $labOrderNumber,
                    'patient_id' => $patient->id,
                    'prescription_id' => $validated['prescription_id'] ?? null,
                    'frame_id' => $frame->id,
                    'lens_catalog_id' => $lens->id,
                    'optician_id' => $request->user()->id,
                    'lab_vendor' => $validated['lab_vendor'] ?: 'In-House Edging',
                    'status' => LabOrder::STATUS_ORDERED,
                    'estimated_completion_date' => now()->addDays(3)->toDateString(),
                    'lab_notes' => $validated['lab_notes'] ?? null,
                ]);

                $inv->update(['lab_order_id' => $labOrder->id]);
                AuditLog::record($request->user(), 'lab_order.routed_from_pos', $labOrder);
            }

            $queueTicket = QueueTicket::where('patient_id', $patient->id)
                ->where('status', QueueTicket::STATUS_DISPENSING)
                ->latest('check_in_time')
                ->first();

            if ($queueTicket) {
                $queueTicket->update([
                    'status' => QueueTicket::STATUS_COMPLETED,
                    'completed_at' => now(),
                ]);
                AuditLog::record($request->user(), 'queue_ticket.completed_at_dispensing', $queueTicket);
            }

            AuditLog::record($request->user(), 'invoice.dispensed_and_paid', $inv);

            return $inv;
        });

        return redirect()->route('admin.dispensing')
            ->with('success', "Dispensing complete! Invoice #{$invoice->invoice_number} generated for {$patient->name}.");
    }
}
