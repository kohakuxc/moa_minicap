<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LabOrder;
use App\Models\QueueTicket;
use App\Models\StockMovement;
use App\Models\User;
use App\Policies\InventoryPolicy;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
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
        $services = ClinicService::where('is_active', true)->orderBy('category')->orderBy('name')->get();
        $frames = Frame::where('is_active', true)->orderBy('brand')->orderBy('model_name')->get();

        $activePrescriptions = $selectedPatient
            ? $selectedPatient->prescriptions()->latest('issued_at')->take(4)->get()
            : collect();

        $recentInvoices = Invoice::with(['patient', 'items', 'labOrder'])
            ->latest('created_at')
            ->paginate(10);

        return view('admin.dispensing', [
            'selectedPatient' => $selectedPatient,
            'patients' => $patients,
            'services' => $services,
            'frames' => $frames,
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
            'service_id' => ['nullable', 'integer', 'exists:clinic_services,id'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', 'exists:clinic_services,id'],
            'frame_id' => ['nullable', 'integer', 'exists:frames,id'],
            'frame_ids' => ['nullable', 'array'],
            'frame_ids.*' => ['integer', 'exists:frames,id'],
            'custom_lens_enabled' => ['nullable', 'boolean'],
            'custom_lens_description' => ['nullable', 'string', 'max:200', 'required_if:custom_lens_enabled,1'],
            'custom_lens_price' => ['nullable', 'numeric', 'min:0', 'required_if:custom_lens_enabled,1'],
            'payment_method' => ['required', 'string', 'in:cash,gcash'],
            'cash_tendered' => ['nullable', 'numeric', 'min:0'],
            'gcash_reference_number' => ['nullable', 'string', 'max:100', 'required_if:payment_method,gcash'],
            'gcash_sender_name' => ['nullable', 'string', 'max:150'],
            'gcash_sender_number' => ['nullable', 'string', 'max:60'],
            'gcash_amount' => ['nullable', 'numeric', 'min:0'],
            'gcash_paid_at' => ['nullable', 'string', 'max:100'],
            'gcash_receipt' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
            'send_to_lab' => ['nullable', 'boolean'],
            'lab_vendor' => ['nullable', 'string', 'max:120'],
            'lab_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $serviceIds = collect($validated['service_ids'] ?? [])
            ->when(! empty($validated['service_id']), fn ($c) => $c->push((int) $validated['service_id']))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $frameIds = collect($validated['frame_ids'] ?? [])
            ->when(! empty($validated['frame_id']), fn ($c) => $c->push((int) $validated['frame_id']))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        $customLensEnabled = (bool) ($validated['custom_lens_enabled'] ?? false);

        if ($serviceIds->isEmpty() && $frameIds->isEmpty() && ! $customLensEnabled) {
            return back()
                ->withInput()
                ->withErrors(['items' => 'Select at least one clinic service or frame to generate an invoice.']);
        }

        $patient = User::findOrFail($validated['patient_id']);
        $services = ClinicService::whereIn('id', $serviceIds)->get();

        $frameCounts = $frameIds->countBy();
        $framesById = Frame::whereIn('id', $frameCounts->keys())->get()->keyBy('id');

        foreach ($frameCounts as $fId => $qty) {
            $frame = $framesById->get($fId);
            if (! $frame || $frame->availableStock() < $qty) {
                return back()
                    ->withInput()
                    ->withErrors(['frame_ids' => 'Insufficient available stock for frame ' . ($frame?->model_name ?? '#' . $fId) . '.']);
            }
        }

        $servicesSubtotal = (float) $services->sum(fn (ClinicService $s): float => (float) $s->fee);
        $framesSubtotal = (float) $frameCounts
            ->map(fn (int $qty, int $fId): float => (float) $framesById->get($fId)->retail_price * $qty)
            ->sum();
        $customLensPrice = $customLensEnabled ? round((float) ($validated['custom_lens_price'] ?? 0), 2) : 0.0;
        $subtotal = round($servicesSubtotal + $framesSubtotal + $customLensPrice, 2);

        $paymentMethod = $validated['payment_method'];
        $cashTendered = null;
        $cashChange = null;
        $gcashReceiptPath = null;

        if ($paymentMethod === Invoice::METHOD_CASH) {
            $cashTendered = isset($validated['cash_tendered']) && $validated['cash_tendered'] !== ''
                ? round((float) $validated['cash_tendered'], 2)
                : $subtotal;

            if ($cashTendered < $subtotal) {
                return back()
                    ->withInput()
                    ->withErrors(['cash_tendered' => 'Cash tendered (₱' . number_format($cashTendered, 2) . ') cannot be less than total due (₱' . number_format($subtotal, 2) . ').']);
            }
            $cashChange = round($cashTendered - $subtotal, 2);
        }

        if ($paymentMethod === Invoice::METHOD_GCASH && $request->hasFile('gcash_receipt')) {
            $gcashReceiptPath = Storage::disk('local')->putFile('gcash-receipts', $request->file('gcash_receipt'));
        }

        $invoice = DB::transaction(function () use (
            $request,
            $validated,
            $patient,
            $services,
            $frameCounts,
            $framesById,
            $customLensEnabled,
            $customLensPrice,
            $subtotal,
            $paymentMethod,
            $cashTendered,
            $cashChange,
            $gcashReceiptPath
        ) {
            $invoiceNumber = 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            $inv = Invoice::create([
                'invoice_number' => $invoiceNumber,
                'patient_id' => $patient->id,
                'subtotal' => $subtotal,
                'discount_amount' => 0.00,
                'patient_payable_amount' => $subtotal,
                'total_paid' => $subtotal,
                'payment_method' => $paymentMethod,
                'cash_tendered' => $cashTendered,
                'cash_change' => $cashChange,
                'gcash_reference_number' => $paymentMethod === Invoice::METHOD_GCASH ? trim((string) ($validated['gcash_reference_number'] ?? '')) : null,
                'gcash_sender_name' => $paymentMethod === Invoice::METHOD_GCASH ? ($validated['gcash_sender_name'] ?? null) : null,
                'gcash_sender_number' => $paymentMethod === Invoice::METHOD_GCASH ? ($validated['gcash_sender_number'] ?? null) : null,
                'gcash_amount' => $paymentMethod === Invoice::METHOD_GCASH && isset($validated['gcash_amount']) && $validated['gcash_amount'] !== '' ? round((float) $validated['gcash_amount'], 2) : null,
                'gcash_paid_at' => $paymentMethod === Invoice::METHOD_GCASH ? ($validated['gcash_paid_at'] ?? null) : null,
                'gcash_receipt_path' => $gcashReceiptPath,
                'payment_status' => Invoice::STATUS_PAID,
                'created_by' => $request->user()->id,
            ]);

            foreach ($services as $service) {
                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    'item_type' => 'service',
                    'item_id' => $service->id,
                    'description' => "Service: {$service->name}",
                    'quantity' => 1,
                    'unit_price' => $service->fee,
                    'line_total' => $service->fee,
                ]);
            }

            $primaryFrame = null;
            foreach ($frameCounts as $fId => $qty) {
                $frame = $framesById->get($fId);
                if (! $primaryFrame) {
                    $primaryFrame = $frame;
                }
                $lineTotal = round((float) $frame->retail_price * $qty, 2);

                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    'item_type' => 'frame',
                    'item_id' => $frame->id,
                    'description' => "Frame: {$frame->brand} {$frame->model_name} ({$frame->sku})",
                    'quantity' => $qty,
                    'unit_price' => $frame->retail_price,
                    'line_total' => $lineTotal,
                ]);

                $this->inventoryService->recordMovement($frame, $request->user(), [
                    'movement_type' => StockMovement::TYPE_SALE,
                    'quantity_delta' => -$qty,
                    'reason_code' => 'pos_sale',
                    'notes' => "Dispensed on {$inv->invoice_number}",
                    'reference' => $inv,
                ]);
            }

            if ($customLensEnabled) {
                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    'item_type' => 'custom_lens',
                    'item_id' => null,
                    'description' => 'Custom Quoted Lens: ' . trim((string) $validated['custom_lens_description']),
                    'quantity' => 1,
                    'unit_price' => $customLensPrice,
                    'line_total' => $customLensPrice,
                ]);
            }

            if ($primaryFrame && ! empty($validated['send_to_lab'])) {
                $labOrderNumber = 'LAB-' . date('Ymd') . '-' . strtoupper(Str::random(4));
                $labNotesParts = array_filter([
                    $customLensEnabled ? 'Quoted Lens: ' . trim((string) $validated['custom_lens_description']) : null,
                    $validated['lab_notes'] ?? null,
                ]);

                $labOrder = LabOrder::create([
                    'order_number' => $labOrderNumber,
                    'patient_id' => $patient->id,
                    'prescription_id' => $validated['prescription_id'] ?? null,
                    'frame_id' => $primaryFrame->id,
                    'lens_catalog_id' => null,
                    'optician_id' => $request->user()->id,
                    'lab_vendor' => $validated['lab_vendor'] ?: 'In-House Edging',
                    'status' => LabOrder::STATUS_ORDERED,
                    'estimated_completion_date' => now()->addDays(3)->toDateString(),
                    'lab_notes' => $labNotesParts ? implode(' | ', $labNotesParts) : null,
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
                if ($queueTicket->appointment_id) {
                    $queueTicket->appointment?->update(['status' => 'completed']);
                }
                AuditLog::record($request->user(), 'queue_ticket.completed_at_dispensing', $queueTicket);
            }

            AuditLog::record($request->user(), 'invoice.dispensed_and_paid', $inv);

            return $inv;
        });

        return redirect()->route('admin.dispensing')
            ->with('success', "Billing complete! Invoice #{$invoice->invoice_number} generated for {$patient->name}.");
    }
}
