<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminRestructureAndPosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    private function createVerifiedUser(string $role, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ], $overrides));
    }

    public function test_admin_sidebar_follows_new_hierarchical_structure_and_dashboard_is_cleaned(): void
    {
        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);

        $response = $this->actingAs($admin)->get('/admin');
        $response->assertOk();

        $html = $response->getContent();

        $sections = [
            'Executive & Desk',
            'Appointments',
            'Clinical Modules',
            'Optical & Financial',
            'Inventory',
            'Governance',
            'Records',
        ];

        $lastPos = -1;
        foreach ($sections as $label) {
            $pos = strpos($html, $label);
            $this->assertNotFalse($pos, "Sidebar missing section: {$label}");
            $this->assertGreaterThan($lastPos, $pos, "Sidebar section {$label} is out of order");
            $lastPos = $pos;
        }

        // Inline dashboard sections removed in favor of dedicated pages
        $response->assertDontSee('Care Queue & Appointments');
        $response->assertDontSee('Patient directory');
        $response->assertDontSee('Prescription vault');
    }

    public function test_appointments_module_lists_filters_and_updates_appointments(): void
    {
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST, ['name' => 'Dr. Elena Cruz']);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, [
            'name' => 'Maria Santos',
            'phone' => '+639171234567',
        ]);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service' => 'Comprehensive Eye Exam',
            'starts_at' => now()->addDays(8)->setTime(10, 0),
            'duration_minutes' => 30,
            'status' => 'requested',
        ]);

        $requestsPage = $this->actingAs($doctor)->get('/admin/appointments/requests');
        $requestsPage->assertOk();
        $requestsPage->assertSee('Maria Santos');

        // Requested appointments do not appear on Awaiting Arrivals until accepted
        $arrivalsBefore = $this->actingAs($doctor)->get('/admin/appointments?q=Maria');
        $arrivalsBefore->assertOk();
        $arrivalsBefore->assertDontSee('Maria Santos');

        // Confirm appointment
        $this->actingAs($doctor)->patch("/admin/appointments/{$appointment->id}", [
            'status' => 'confirmed',
        ])->assertRedirect();

        $this->assertSame('confirmed', $appointment->fresh()->status);

        // Now accepted appointment appears on Awaiting Arrivals
        $arrivalsAfter = $this->actingAs($doctor)->get('/admin/appointments?q=Maria');
        $arrivalsAfter->assertOk();
        $arrivalsAfter->assertSee('Maria Santos');
        $arrivalsAfter->assertSee('Comprehensive Eye Exam');

        // Cancel requires reason
        $this->actingAs($doctor)->patch("/admin/appointments/{$appointment->id}", [
            'status' => 'cancelled',
            'reason' => 'No',
        ])->assertSessionHasErrors('reason');

        $this->actingAs($doctor)->patch("/admin/appointments/{$appointment->id}", [
            'status' => 'cancelled',
            'reason' => 'Patient requested cancellation by phone.',
        ])->assertRedirect();

        $this->assertSame('cancelled', $appointment->fresh()->status);
    }

    public function test_inventory_alerts_page_loads_under_inventory_module(): void
    {
        $admin = $this->createVerifiedUser(User::ROLE_ADMIN);

        Frame::create([
            'sku' => 'MOA-LOW-001',
            'brand' => 'Aether',
            'model_name' => 'LowStockModel',
            'category' => 'spectacle',
            'shape' => 'round',
            'material' => 'titanium',
            'color' => 'Gold',
            'gender' => 'unisex',
            'eye_size' => 50,
            'bridge_size' => 18,
            'temple_length' => 140,
            'retail_price' => 3500.00,
            'stock_quantity' => 1,
            'reorder_threshold' => 4,
            'is_active' => true,
        ]);

        $page = $this->actingAs($admin)->get('/admin/inventory/alerts');
        $page->assertOk();
        $page->assertSee('LowStockModel');
        $page->assertSee('1 left (Min: 4)');
    }

    public function test_gcash_pos_checkout_records_reference_sender_and_receipt_screenshot(): void
    {
        Storage::fake('local');

        $receptionist = $this->createVerifiedUser(User::ROLE_RECEPTIONIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Carlos Mendoza']);

        $service = ClinicService::create([
            'name' => 'Visual Acuity Screening',
            'slug' => 'visual-acuity-screening',
            'category' => 'clinical',
            'duration_minutes' => 20,
            'fee' => 500.00,
            'is_active' => true,
        ]);

        $frame = Frame::create([
            'sku' => 'FRM-GCASH-01',
            'brand' => 'Komorebi',
            'model_name' => 'Aki',
            'color' => 'black',
            'gender' => 'unisex',
            'eye_size' => 50,
            'bridge_size' => 19,
            'temple_length' => 145,
            'retail_price' => 2500.00,
            'stock_quantity' => 5,
            'reorder_threshold' => 2,
            'is_active' => true,
        ]);

        // Reject insufficient cash tendered (mandatory consultation fee 1500 + 500 service + 2500 frame + 6000 lens)
        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 High-Index AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Fit lens to frame.',
            'payment_plan' => 'full',
            'payment_method' => 'cash',
            'cash_tendered' => 500.00,
        ])->assertSessionHasErrors('cash_tendered');

        // Reject insufficient cash tendered when service is also selected
        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'service_ids' => [$service->id],
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 High-Index AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Fit lens to frame.',
            'payment_plan' => 'full',
            'payment_method' => 'cash',
            'cash_tendered' => 200.00,
        ])->assertSessionHasErrors('cash_tendered');

        // GCash checkout requires reference number
        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'service_ids' => [$service->id],
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 High-Index AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Fit lens to frame.',
            'payment_plan' => 'full',
            'payment_method' => 'gcash',
        ])->assertSessionHasErrors('gcash_reference_number');

        // Use raw valid 1x1 PNG bytes so this test does not depend on ext-gd.
        $minimalPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $screenshot = UploadedFile::fake()->createWithContent('gcash-receipt.png', $minimalPng);

        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'service_ids' => [$service->id],
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 High-Index AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Fit lens to frame.',
            'payment_plan' => 'full',
            'payment_method' => 'gcash',
            'gcash_reference_number' => '0024812941823',
            'gcash_sender_name' => 'Carlos Mendoza',
            'gcash_sender_number' => '0917 555 0199',
            'gcash_amount' => 500.00,
            'gcash_paid_at' => 'Dec 04, 2026 2:15 PM',
            'gcash_receipt' => $screenshot,
        ])->assertRedirect(route('admin.lab-orders'));

        $invoice = Invoice::where('gcash_reference_number', '0024812941823')->firstOrFail();
        $this->assertSame('gcash', $invoice->payment_method);
        $this->assertSame('Carlos Mendoza', $invoice->gcash_sender_name);
        $this->assertSame('0917 555 0199', $invoice->gcash_sender_number);
        $this->assertNotNull($invoice->gcash_receipt_path);
        $this->assertNotEmpty($invoice->gcash_receipt_data);
        $this->assertStringStartsWith('image/', (string) $invoice->gcash_receipt_mime);
        $payment = $invoice->payments()->firstOrFail();
        $this->assertSame($invoice->gcash_receipt_data, $payment->gcash_receipt_data);
        Storage::disk('local')->assertExists($invoice->gcash_receipt_path);

        $dispensingPage = $this->actingAs($receptionist)->get('/admin/dispensing');
        $dispensingPage->assertOk()
            ->assertSee('name="gcash_reference_number"', false)
            ->assertDontSee('name="gcash_sender_name"', false)
            ->assertDontSee('name="gcash_sender_number"', false)
            ->assertDontSee('name="gcash_amount"', false)
            ->assertDontSee('name="gcash_paid_at"', false)
            ->assertSee('View Receipt');

        $billingPage = $this->actingAs($receptionist)->get('/admin/billing');
        $billingPage->assertOk();
        $billingPage->assertSee('0024812941823');
        $billingPage->assertSee('View GCash Screenshot');

        // Verify receipt image still serves from the database even if local disk file is missing
        Storage::disk('local')->delete($invoice->gcash_receipt_path);
        $this->actingAs($receptionist)->get("/admin/billing/{$invoice->id}/gcash-receipt")
            ->assertOk()
            ->assertHeader('Content-Type', $invoice->gcash_receipt_mime);
        $this->actingAs($patient)->get("/admin/billing/{$invoice->id}/gcash-receipt")->assertForbidden();
    }

    public function test_records_pages_for_patients_prescriptions_and_audit_logs(): void
    {
        $admin = $this->createVerifiedUser(User::ROLE_ADMIN, ['name' => 'Admin Reyes']);
        $doctor = $this->createVerifiedUser(User::ROLE_OPTOMETRIST, ['name' => 'Dr. Clara Lim']);

        $patientA = $this->createVerifiedUser(User::ROLE_PATIENT, [
            'name' => 'Juan Dela Cruz',
            'phone' => '+639181112222',
        ]);
        $patientB = $this->createVerifiedUser(User::ROLE_PATIENT, [
            'name' => 'Ana Bautista',
            'phone' => '+639193334444',
        ]);

        Prescription::create([
            'user_id' => $patientA->id,
            'doctor_id' => $doctor->id,
            'eye' => 'OD',
            'rx_type' => 'spectacle',
            'sphere' => -1.50,
            'cylinder' => -0.50,
            'axis' => 90,
            'pd' => 62.0,
            'is_verified' => true,
            'issued_at' => now()->toDateString(),
            'expires_at' => now()->addYears(2)->toDateString(),
        ]);

        AuditLog::record($doctor, 'prescription.created', $patientA);
        AuditLog::record($admin, 'invoice.dispensed_and_paid', $patientB);

        // Patients search by name and contact number
        $byName = $this->actingAs($admin)->get('/admin/patients?q=Juan');
        $byName->assertOk();
        $byName->assertSee('Juan Dela Cruz');
        $byName->assertDontSee('Ana Bautista');

        $byPhone = $this->actingAs($admin)->get('/admin/patients?q=3334444');
        $byPhone->assertOk();
        $byPhone->assertSee('Ana Bautista');
        $byPhone->assertDontSee('Juan Dela Cruz');

        // Unified patient detail view tabs
        foreach (['appointments', 'clinical', 'prescriptions', 'invoices'] as $tab) {
            $this->actingAs($admin)->get("/admin/patients/{$patientA->id}?tab={$tab}")
                ->assertOk()
                ->assertSee('Juan Dela Cruz');
        }

        // Prescriptions vault page
        $rxPage = $this->actingAs($admin)->get('/admin/prescriptions');
        $rxPage->assertOk();
        $rxPage->assertSee('Juan Dela Cruz');
        $rxPage->assertSee('Dr. Clara Lim');

        // Audit logs filters & CSV export
        $auditPage = $this->actingAs($admin)->get('/admin/audit-logs?role=optometrist&category=clinical');
        $auditPage->assertOk();
        $auditPage->assertSee('prescription.created');
        $auditPage->assertDontSee('invoice.dispensed_and_paid');

        $csvResponse = $this->actingAs($admin)->get('/admin/audit-logs/export');
        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
    }

    public function test_clinic_services_reset_and_only_doctors_appear_until_added_in_governance(): void
    {
        $admin = $this->createVerifiedUser(User::ROLE_ADMIN, ['name' => 'Clinic Administrator']);
        $drMoa = $this->createVerifiedUser(User::ROLE_OPTOMETRIST, ['name' => 'Dr. MOA']);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT);

        $expectedServices = [
            'Pediatric, Strabismus & Vision Therapy',
            'Myopia Control',
            'Scleral & Corneal GP Contact Lenses',
            'Low Vision',
            'Color Vision',
            'Depth Perception',
            'Sports Vision',
        ];

        $this->assertSame(7, \App\Models\ClinicService::count());
        $this->assertDatabaseMissing('clinic_services', ['slug' => 'prosthetic-artificial-eye']);
        foreach ($expectedServices as $name) {
            $this->assertDatabaseHas('clinic_services', [
                'name' => $name,
                'fee' => 0.00,
                'is_active' => true,
            ]);
        }

        // Plain admin is excluded from patient booking doctor list; Dr. MOA appears
        $bookingPage = $this->actingAs($patient)->get('/appointments/create');
        $bookingPage->assertOk();
        $bookingPage->assertSee('Dr. MOA');
        $bookingPage->assertDontSee('Clinic Administrator');
        $bookingPage->assertDontSee('Comprehensive Eye Exam');
        $bookingPage->assertSee('Depth Perception');

        // Adding a new optometrist via Governance clears cache and shows up on booking page
        $this->actingAs($admin)->post('/admin/staff', [
            'name' => 'Dr. Mateo Reyes',
            'email' => 'mateo.reyes@moa.test',
            'role' => User::ROLE_OPTOMETRIST,
            'password' => 'Password123!',
        ])->assertRedirect();

        $refreshedBooking = $this->actingAs($patient)->get('/appointments/create');
        $refreshedBooking->assertOk();
        $refreshedBooking->assertSee('Dr. Mateo Reyes');
    }

    public function test_pos_clinic_services_only_allows_single_selection_at_a_time(): void
    {
        $receptionist = $this->createVerifiedUser(User::ROLE_RECEPTIONIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Single Service Patient']);

        $svcOne = ClinicService::create([
            'name' => 'Color Vision',
            'slug' => 'color-vision-test',
            'category' => 'clinical',
            'duration_minutes' => 20,
            'fee' => 0.00,
            'is_active' => true,
        ]);

        $svcTwo = ClinicService::create([
            'name' => 'Depth Perception',
            'slug' => 'depth-perception-test',
            'category' => 'clinical',
            'duration_minutes' => 20,
            'fee' => 0.00,
            'is_active' => true,
        ]);

        $this->actingAs($receptionist)->get('/admin/dispensing')
            ->assertOk()
            ->assertSee('onchange="onServiceCheckChange(this)"', false)
            ->assertSee('(optional; select one at a time, no separate fee)');

        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'service_ids' => [$svcOne->id, $svcTwo->id],
            'payment_method' => 'cash',
            'cash_tendered' => 1500.00,
        ])->assertSessionHasErrors('service_ids');
    }

    public function test_pos_checkout_requires_frame_specialty_lens_and_supplier_dispatch_fields(): void
    {
        $receptionist = $this->createVerifiedUser(User::ROLE_RECEPTIONIST);
        $patient = $this->createVerifiedUser(User::ROLE_PATIENT, ['name' => 'Required Fields Patient']);

        $this->actingAs($receptionist)->get('/admin/dispensing')
            ->assertOk()
            ->assertSee("flagMissing(frameSelects[0], 'Eyewear Frame from Inventory')", false)
            ->assertSee("flagMissing(customLensToggle, 'Order Specialty Prescription Lens from Supplier')", false)
            ->assertSee("flagMissing(lensDesc, 'Lens Specs & Quote Notes')", false)
            ->assertSee("flagMissing(lensPrice, 'Quoted Lens Price (min ₱6,000)')", false)
            ->assertSee("flagMissing(sendToLabCheck, 'Dispatch Frame & Lens Request to Supplier')", false)
            ->assertSee("flagMissing(supplierEmail, 'Supplier Email (Direct Request)')", false)
            ->assertSee("flagMissing(labVendor, 'Lab / Supplier Facility Name')", false)
            ->assertSee("flagMissing(labNotes, 'Fabrication & Frame-Fitting Notes')", false);

        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'payment_method' => 'cash',
            'cash_tendered' => 15000.00,
        ])->assertSessionHasErrors([
            'custom_lens_enabled',
            'custom_lens_description',
            'custom_lens_price',
            'send_to_lab',
            'supplier_email',
            'lab_vendor',
            'lab_notes',
        ]);

        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.67 High-Index AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Fit Rx lens into clinic frame.',
            'payment_method' => 'cash',
            'cash_tendered' => 15000.00,
        ])->assertSessionHasErrors('frame_ids');
    }

    public function test_payments_flash_autoprint_receipt_and_render_monochrome_black_and_white_receipt(): void
    {
        $receptionist = User::factory()->create(['role' => User::ROLE_RECEPTIONIST, 'email_verified_at' => now()]);
        $patient = User::factory()->create(['role' => User::ROLE_PATIENT, 'name' => 'Receipt Patient', 'email_verified_at' => now()]);

        $frame = Frame::create([
            'sku' => 'FRM-RCP-001',
            'brand' => 'MOA Optical',
            'model_name' => 'Classic Tortoise',
            'retail_price' => 4000.00,
            'cost_price' => 2000.00,
            'stock_quantity' => 5,
            'reorder_threshold' => 1,
            'is_active' => true,
        ]);

        // 1. POS Checkout (50% down-payment via cash)
        $checkout = $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 Polycarbonate AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Edge for Classic Tortoise.',
            'payment_plan' => 'down_payment',
            'payment_method' => 'cash',
            'cash_tendered' => 6000.00,
        ]);

        $checkout->assertRedirect(route('admin.lab-orders'));
        $checkout->assertSessionHas('receipt_url');

        $invoice = Invoice::latest('id')->firstOrFail();
        $expectedReceiptUrl = route('admin.billing.receipt', ['invoice' => $invoice, 'autoprint' => 1]);
        $checkout->assertSessionHas('receipt_url', $expectedReceiptUrl);

        // Lab orders banner after redirect renders Print Receipt link + auto-open script
        $this->actingAs($receptionist)
            ->withSession([
                'success' => 'Billing complete!',
                'receipt_url' => $expectedReceiptUrl,
                'receipt_invoice_number' => $invoice->invoice_number,
            ])
            ->get('/admin/lab-orders')
            ->assertOk()
            ->assertSee('Print Receipt')
            ->assertSee($expectedReceiptUrl, false);

        // Printable receipt uses pure white background (#ffffff), black text (#000000), and window.print()
        $receiptView = $this->actingAs($receptionist)->get($expectedReceiptUrl);
        $receiptView->assertOk()
            ->assertSee('Official Receipt')
            ->assertSee($invoice->invoice_number)
            ->assertSee('Receipt Patient')
            ->assertSee('background: #ffffff;')
            ->assertSee('color: #000000;')
            ->assertSee('width: 80mm;')
            ->assertSee('size: 80mm auto;')
            ->assertSee('window.print()', false);

        // 2. Remaining 50% balance settlement in Billing also flashes autoprint receipt_url
        $balanceResponse = $this->actingAs($receptionist)->post("/admin/billing/{$invoice->id}/collect-balance", [
            'payment_method' => 'cash',
            'cash_tendered' => $invoice->remainingBalance(),
        ]);

        $balanceResponse->assertRedirect()
            ->assertSessionHas('receipt_url', $expectedReceiptUrl);

        $this->actingAs($receptionist)->get(route('admin.billing.receipt', $invoice))
            ->assertOk()
            ->assertSee('PAID')
            ->assertSee('Balance Settlement');
    }

    public function test_duplicate_gcash_reference_number_is_rejected_on_pos_and_balance_collection(): void
    {
        $receptionist = User::factory()->create(['role' => User::ROLE_RECEPTIONIST, 'email_verified_at' => now()]);
        $patient = User::factory()->create(['role' => User::ROLE_PATIENT, 'email_verified_at' => now()]);

        $frame = Frame::create([
            'sku' => 'FRM-DUP-GCASH',
            'brand' => 'MOA Optical',
            'model_name' => 'Signature',
            'retail_price' => 4000.00,
            'cost_price' => 2000.00,
            'stock_quantity' => 5,
            'reorder_threshold' => 1,
            'is_active' => true,
        ]);

        // 1. First payment uses GCash Ref # 9988776655443 (50% down-payment)
        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 High-Index AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Fit lens.',
            'payment_plan' => 'down_payment',
            'payment_method' => 'gcash',
            'gcash_reference_number' => '9988776655443',
        ])->assertRedirect(route('admin.lab-orders'));

        $this->assertSame(1, Invoice::where('gcash_reference_number', '9988776655443')->count());
        $partialInvoice = Invoice::latest('id')->firstOrFail();

        // 2. Another POS checkout with the exact same GCash Ref # must be rejected
        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 High-Index AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Duplicate attempt.',
            'payment_plan' => 'full',
            'payment_method' => 'gcash',
            'gcash_reference_number' => '9988776655443',
        ])->assertSessionHasErrors('gcash_reference_number');

        $this->assertSame(1, Invoice::count());

        // 3. Reusing that same GCash Ref # on 2nd-half balance collection must also be rejected
        $this->actingAs($receptionist)->post("/admin/billing/{$partialInvoice->id}/collect-balance", [
            'payment_method' => 'gcash',
            'gcash_reference_number' => '9988776655443',
        ])->assertSessionHasErrors('gcash_reference_number');

        $this->assertSame(Invoice::STATUS_PARTIALLY_PAID, $partialInvoice->fresh()->payment_status);
    }
}
