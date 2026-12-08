<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\ClinicSetting;
use App\Models\Consultation;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\LabOrder;
use App\Models\QueueTicket;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Policies\InventoryPolicy;
use App\Services\InventoryService;
use App\Services\SupplierOrderNotifier;
use App\Support\ReceiptImageHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DispensingController extends Controller
{
    public function __construct(
        protected InventoryService $inventoryService,
        protected SupplierOrderNotifier $supplierOrderNotifier
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Invoice::class);

        $consultationId = $request->query('consultation_id');
        $selectedConsultation = $consultationId
            ? Consultation::with(['patient', 'clinicalExamination.prescriptions', 'appointment'])->find($consultationId)
            : null;

        $selectedPatientId = $request->query('patient_id') ?: $selectedConsultation?->patient_id;
        $selectedPatient = $selectedPatientId ? User::with('prescriptions')->find($selectedPatientId) : null;

        $patients = User::where('role', User::ROLE_PATIENT)->orderBy('name')->get(['id', 'name', 'email', 'phone']);
        $services = ClinicService::where('is_active', true)->orderBy('category')->orderBy('name')->get();
        $frames = Frame::where('is_active', true)->orderBy('brand')->orderBy('model_name')->get();
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name', 'contact_person', 'email']);
        $dispensingQueue = QueueTicket::with(['patient', 'clinicService'])
            ->where('status', QueueTicket::STATUS_DISPENSING)
            ->orderBy('check_in_time')
            ->get();

        $activePrescriptions = collect();
        $prescriptionGroups = collect();
        if ($selectedPatient) {
            $prioritizedExamId = $selectedConsultation?->clinical_examination_id;
            $rxQuery = $selectedPatient->prescriptions()->latest('issued_at')->latest('id');
            if ($prioritizedExamId) {
                $rxQuery->orderByRaw('CASE WHEN examination_id = ? THEN 0 ELSE 1 END', [$prioritizedExamId]);
            }
            $activePrescriptions = $rxQuery->take(8)->get();

            $prescriptionGroups = $activePrescriptions
                ->groupBy(fn ($rx) => $rx->examination_id ? 'exam_' . $rx->examination_id : 'single_' . $rx->id)
                ->map(function ($group) use ($prioritizedExamId, $selectedConsultation) {
                    $ordered = $group->sortBy(fn ($rx) => $rx->eye === 'OD' ? 0 : 1)->values();
                    $first = $ordered->first();
                    $isCurrent = $prioritizedExamId && (int) $first->examination_id === (int) $prioritizedExamId;

                    $eyeParts = $ordered->map(function ($rxItem): string {
                        $parts = [
                            "{$rxItem->eye}: SPH " . ($rxItem->sphere ?? '0.00'),
                            'CYL ' . ($rxItem->cylinder ?? '0.00'),
                            'AXIS ' . ($rxItem->axis ?? '0'),
                        ];
                        if ($rxItem->add !== null) {
                            $parts[] = 'ADD ' . $rxItem->add;
                        }
                        if ($rxItem->pd !== null) {
                            $parts[] = 'PD ' . $rxItem->pd . 'mm';
                        }

                        return implode(' ', $parts);
                    })->implode(' | ');

                    $remarksText = $isCurrent && filled($selectedConsultation?->remarks)
                        ? trim((string) $selectedConsultation->remarks)
                        : null;

                    $specsSummary = implode(' — ', array_filter([$remarksText, $eyeParts]));

                    return [
                        'primary_id' => $first->id,
                        'issued_at' => $first->issued_at,
                        'rx_type' => $first->rx_type,
                        'is_current_consultation' => $isCurrent,
                        'items' => $ordered,
                        'specs_summary' => $specsSummary,
                    ];
                })
                ->values();
        }

        $prefilledLensSpecs = $prescriptionGroups->first()['specs_summary'] ?? '';
        if ($prefilledLensSpecs === '' && $selectedConsultation) {
            $consultationEyeParts = collect([
                'OD' => [
                    'sph' => $selectedConsultation->manifest_od_sph ?? $selectedConsultation->habitual_od_sph,
                    'cyl' => $selectedConsultation->manifest_od_cyl ?? $selectedConsultation->habitual_od_cyl,
                    'axis' => $selectedConsultation->manifest_od_axis ?? $selectedConsultation->habitual_od_axis,
                    'add' => $selectedConsultation->manifest_od_add ?? $selectedConsultation->manifest_add ?? $selectedConsultation->habitual_od_add,
                    'pd' => $selectedConsultation->manifest_od_pd ?? $selectedConsultation->habitual_od_pd,
                ],
                'OS' => [
                    'sph' => $selectedConsultation->manifest_os_sph ?? $selectedConsultation->habitual_os_sph,
                    'cyl' => $selectedConsultation->manifest_os_cyl ?? $selectedConsultation->habitual_os_cyl,
                    'axis' => $selectedConsultation->manifest_os_axis ?? $selectedConsultation->habitual_os_axis,
                    'add' => $selectedConsultation->manifest_os_add ?? $selectedConsultation->manifest_add ?? $selectedConsultation->habitual_os_add,
                    'pd' => $selectedConsultation->manifest_os_pd ?? $selectedConsultation->habitual_os_pd,
                ],
            ])->filter(fn (array $eye): bool => $eye['sph'] !== null || $eye['cyl'] !== null)
                ->map(function (array $eye, string $label): string {
                    $parts = [
                        "{$label}: SPH " . ($eye['sph'] ?? '0.00'),
                        'CYL ' . ($eye['cyl'] ?? '0.00'),
                        'AXIS ' . ($eye['axis'] ?? '0'),
                    ];
                    if ($eye['add'] !== null) {
                        $parts[] = 'ADD ' . $eye['add'];
                    }
                    if ($eye['pd'] !== null) {
                        $parts[] = 'PD ' . $eye['pd'] . 'mm';
                    }

                    return implode(' ', $parts);
                })
                ->implode(' | ');

            $remarksText = filled($selectedConsultation->remarks)
                ? trim((string) $selectedConsultation->remarks)
                : null;

            $prefilledLensSpecs = implode(' — ', array_filter([$remarksText, $consultationEyeParts]));
        }

        $preselectedServiceIds = [];
        if ($selectedConsultation) {
            $apptServiceId = $selectedConsultation->appointment?->service_id;
            if ($apptServiceId && $services->contains('id', $apptServiceId)) {
                $preselectedServiceIds[] = (int) $apptServiceId;
            } elseif (filled($selectedConsultation->reason_for_visit)) {
                $reasonLower = Str::lower(trim($selectedConsultation->reason_for_visit));
                foreach ($services as $svc) {
                    $svcLower = Str::lower(trim($svc->name));
                    if ($svcLower === $reasonLower || str_contains($reasonLower, $svcLower) || str_contains($svcLower, $reasonLower)) {
                        $preselectedServiceIds[] = (int) $svc->id;
                        break;
                    }
                }
            }
        }

        $recentInvoices = Invoice::with(['patient', 'items', 'payments', 'labOrder'])
            ->latest('created_at')
            ->paginate(10);

        return view('admin.dispensing', [
            'selectedPatient' => $selectedPatient,
            'selectedConsultation' => $selectedConsultation,
            'patients' => $patients,
            'services' => $services,
            'frames' => $frames,
            'suppliers' => $suppliers,
            'dispensingQueue' => $dispensingQueue,
            'activePrescriptions' => $activePrescriptions,
            'prescriptionGroups' => $prescriptionGroups,
            'prefilledLensSpecs' => $prefilledLensSpecs,
            'preselectedServiceIds' => array_values(array_unique($preselectedServiceIds)),
            'recentInvoices' => $recentInvoices,
            'consultationFee' => ClinicSetting::consultationFee(),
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
            'retail_price' => ['required', 'numeric', 'min:2000'],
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
            'service_ids' => ['nullable', 'array', 'max:1'],
            'service_ids.*' => ['integer', 'exists:clinic_services,id'],
            'frame_id' => ['nullable', 'integer', 'exists:frames,id'],
            'frame_ids' => ['nullable', 'array'],
            'frame_ids.*' => ['integer', 'exists:frames,id'],
            'custom_lens_enabled' => ['accepted'],
            'custom_lens_description' => ['required', 'string', 'max:200'],
            'custom_lens_price' => ['required', 'numeric', 'min:6000'],
            'payment_plan' => ['nullable', 'string', 'in:full,down_payment'],
            'payment_method' => ['required', 'string', 'in:cash,gcash'],
            'cash_tendered' => ['nullable', 'numeric', 'min:0'],
            'gcash_reference_number' => ['nullable', 'string', 'max:100', 'required_if:payment_method,gcash', 'regex:/^\d+$/'],
            'gcash_sender_name' => ['nullable', 'string', 'max:150'],
            'gcash_sender_number' => ['nullable', 'string', 'max:60'],
            'gcash_amount' => ['nullable', 'numeric', 'min:0'],
            'gcash_paid_at' => ['nullable', 'string', 'max:100'],
            'gcash_receipt' => ReceiptImageHelper::validationRules(),
            'send_to_lab' => ['accepted'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'supplier_email' => ['required', 'email', 'max:255'],
            'lab_vendor' => ['required', 'string', 'max:120'],
            'lab_notes' => ['required', 'string', 'max:1000'],
        ], [
            'custom_lens_enabled.accepted' => 'Order Specialty Prescription Lens from Supplier is required.',
            'custom_lens_description.required' => 'Lens Specs & Quote Notes is required.',
            'custom_lens_price.required' => 'Quoted Lens Price (min ₱6,000) is required.',
            'send_to_lab.accepted' => 'Dispatch Frame & Lens Request to Supplier is required.',
            'supplier_email.required' => 'Supplier Email (Direct Request) is required.',
            'lab_vendor.required' => 'Lab / Supplier Facility Name is required.',
            'lab_notes.required' => 'Fabrication & Frame-Fitting Notes is required.',
            'gcash_reference_number.regex' => 'GCash Reference Number must contain numbers only.',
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

        if ($frameIds->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'frame_ids' => 'Please select an Eyewear Frame from Inventory.',
            ]);
        }

        $consultationFeeAmount = ClinicSetting::consultationFee();
        $includeConsultationFee = $consultationFeeAmount > 0;
        $customLensEnabled = (bool) ($validated['custom_lens_enabled'] ?? false);

        if (! $includeConsultationFee && $serviceIds->isEmpty() && $frameIds->isEmpty() && ! $customLensEnabled) {
            return back()
                ->withInput()
                ->withErrors(['items' => 'Select at least one billable item or configure a Doctor / Consultation Fee to generate an invoice.']);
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
        $subtotal = round($consultationFeeAmount + $servicesSubtotal + $framesSubtotal + $customLensPrice, 2);

        $hasGlassesOrder = $frameCounts->isNotEmpty() || $customLensEnabled;
        $isDownPayment = ($validated['payment_plan'] ?? 'full') === 'down_payment' && $hasGlassesOrder;
        $amountDueNow = $isDownPayment ? round($subtotal / 2, 2) : $subtotal;
        $balanceDue = round($subtotal - $amountDueNow, 2);
        $paymentStatus = $balanceDue > 0 ? Invoice::STATUS_PARTIALLY_PAID : Invoice::STATUS_PAID;

        $paymentMethod = $validated['payment_method'];
        $cashTendered = null;
        $cashChange = null;
        $gcashReceiptPath = null;
        $gcashReceiptData = null;
        $gcashReceiptMime = null;

        if ($paymentMethod === Invoice::METHOD_CASH) {
            $cashTendered = isset($validated['cash_tendered']) && $validated['cash_tendered'] !== ''
                ? round((float) $validated['cash_tendered'], 2)
                : $amountDueNow;

            if ($cashTendered < $amountDueNow) {
                return back()
                    ->withInput()
                    ->withErrors(['cash_tendered' => 'Cash tendered (₱' . number_format($cashTendered, 2) . ') cannot be less than amount due now (₱' . number_format($amountDueNow, 2) . ').']);
            }
            $cashChange = round($cashTendered - $amountDueNow, 2);
        }

        if ($paymentMethod === Invoice::METHOD_GCASH && $request->hasFile('gcash_receipt')) {
            $storedReceipt = ReceiptImageHelper::store($request->file('gcash_receipt'));
            $gcashReceiptPath = $storedReceipt['path'] ?: null;
            $gcashReceiptData = $storedReceipt['data'];
            $gcashReceiptMime = $storedReceipt['mime'];
        }

        $supplier = ! empty($validated['supplier_id']) ? Supplier::find($validated['supplier_id']) : null;

        $result = DB::transaction(function () use (
            $request,
            $validated,
            $patient,
            $includeConsultationFee,
            $consultationFeeAmount,
            $services,
            $frameCounts,
            $framesById,
            $customLensEnabled,
            $customLensPrice,
            $subtotal,
            $isDownPayment,
            $amountDueNow,
            $balanceDue,
            $paymentStatus,
            $paymentMethod,
            $cashTendered,
            $cashChange,
            $gcashReceiptPath,
            $gcashReceiptData,
            $gcashReceiptMime,
            $supplier
        ) {
            $invoiceNumber = 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            $inv = Invoice::create([
                'invoice_number' => $invoiceNumber,
                'patient_id' => $patient->id,
                'subtotal' => $subtotal,
                'discount_amount' => 0.00,
                'patient_payable_amount' => $subtotal,
                'total_paid' => $amountDueNow,
                'balance_due' => $balanceDue,
                'payment_method' => $paymentMethod,
                'cash_tendered' => $cashTendered,
                'cash_change' => $cashChange,
                'gcash_reference_number' => $paymentMethod === Invoice::METHOD_GCASH ? trim((string) ($validated['gcash_reference_number'] ?? '')) : null,
                'gcash_sender_name' => $paymentMethod === Invoice::METHOD_GCASH ? ($validated['gcash_sender_name'] ?? null) : null,
                'gcash_sender_number' => $paymentMethod === Invoice::METHOD_GCASH ? ($validated['gcash_sender_number'] ?? null) : null,
                'gcash_amount' => $paymentMethod === Invoice::METHOD_GCASH && isset($validated['gcash_amount']) && $validated['gcash_amount'] !== '' ? round((float) $validated['gcash_amount'], 2) : null,
                'gcash_paid_at' => $paymentMethod === Invoice::METHOD_GCASH ? ($validated['gcash_paid_at'] ?? null) : null,
                'gcash_receipt_path' => $gcashReceiptPath,
                'gcash_receipt_data' => $gcashReceiptData,
                'gcash_receipt_mime' => $gcashReceiptMime,
                'payment_status' => $paymentStatus,
                'created_by' => $request->user()->id,
            ]);

            InvoicePayment::create([
                'invoice_id' => $inv->id,
                'installment_type' => $isDownPayment ? InvoicePayment::TYPE_DOWN_PAYMENT : InvoicePayment::TYPE_FULL,
                'amount' => $amountDueNow,
                'payment_method' => $paymentMethod,
                'cash_tendered' => $cashTendered,
                'cash_change' => $cashChange,
                'gcash_reference_number' => $inv->gcash_reference_number,
                'gcash_sender_name' => $inv->gcash_sender_name,
                'gcash_sender_number' => $inv->gcash_sender_number,
                'gcash_amount' => $inv->gcash_amount,
                'gcash_paid_at' => $inv->gcash_paid_at,
                'gcash_receipt_path' => $gcashReceiptPath,
                'gcash_receipt_data' => $gcashReceiptData,
                'gcash_receipt_mime' => $gcashReceiptMime,
                'received_by' => $request->user()->id,
                'paid_at' => now(),
            ]);

            if ($includeConsultationFee) {
                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    'item_type' => 'consultation',
                    'item_id' => null,
                    'description' => 'Doctor / Consultation Fee',
                    'quantity' => 1,
                    'unit_price' => $consultationFeeAmount,
                    'line_total' => $consultationFeeAmount,
                ]);
            }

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

            $labOrder = null;
            if (($primaryFrame || $customLensEnabled) && ! empty($validated['send_to_lab'])) {
                $labOrderNumber = 'LAB-' . date('Ymd') . '-' . strtoupper(Str::random(4));
                $labNotesParts = array_filter([
                    $customLensEnabled ? 'Quoted Lens: ' . trim((string) $validated['custom_lens_description']) : null,
                    $validated['lab_notes'] ?? null,
                ]);

                $resolvedSupplier = $supplier ?: ($primaryFrame?->supplier);
                $supplierName = $resolvedSupplier?->name ?: ($validated['lab_vendor'] ?: 'External Lens Supplier');
                $supplierEmail = trim((string) ($validated['supplier_email'] ?? $resolvedSupplier?->email ?? '')) ?: null;

                $labOrder = LabOrder::create([
                    'order_number' => $labOrderNumber,
                    'patient_id' => $patient->id,
                    'prescription_id' => $validated['prescription_id'] ?? null,
                    'frame_id' => $primaryFrame?->id,
                    'lens_catalog_id' => null,
                    'optician_id' => $request->user()->id,
                    'supplier_id' => $resolvedSupplier?->id,
                    'lab_vendor' => $supplierName,
                    'supplier_email' => $supplierEmail,
                    'status' => LabOrder::STATUS_ORDERED,
                    'estimated_completion_date' => now()->addDays(max(3, (int) ($resolvedSupplier?->lead_time_days ?? 3)))->toDateString(),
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

            return ['invoice' => $inv, 'labOrder' => $labOrder];
        });

        $invoice = $result['invoice'];
        $labOrder = $result['labOrder'];

        $supplierMailNotice = '';
        if ($labOrder && filled($labOrder->supplier_email)) {
            $mailResult = $this->supplierOrderNotifier->sendOrderEmail($labOrder, $request->user());
            $supplierMailNotice = $mailResult['sent']
                ? " Supplier request emailed to {$mailResult['recipient']}."
                : " Supplier order {$labOrder->order_number} saved, but email failed ({$mailResult['error']}). You can resend it from Lens Status.";
        }

        $paymentNote = $invoice->isPartiallyPaid()
            ? ' 50% down-payment (₱' . number_format((float) $invoice->total_paid, 2) . ') recorded; remaining pickup balance is ₱' . number_format($invoice->remainingBalance(), 2) . '.'
            : '';

        return redirect()->route($labOrder ? 'admin.lab-orders' : 'admin.dispensing')
            ->with('success', "Billing complete! Invoice #{$invoice->invoice_number} generated for {$patient->name}.{$paymentNote}{$supplierMailNotice}")
            ->with('receipt_url', route('admin.billing.receipt', ['invoice' => $invoice, 'autoprint' => 1]))
            ->with('receipt_invoice_number', $invoice->invoice_number);
    }
}
