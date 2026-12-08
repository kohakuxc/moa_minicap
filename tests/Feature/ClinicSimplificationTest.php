<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ClinicService;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LensCatalog;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClinicSimplificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    private function createVerifiedStaff(string $role, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ], $overrides));
    }

    private function createVerifiedPatient(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_PATIENT,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
    }

    public function test_hmo_tables_and_columns_are_dropped_by_migration(): void
    {
        $this->assertFalse(Schema::hasTable('hmo_providers'));
        $this->assertFalse(Schema::hasTable('hmo_claims'));
        $this->assertFalse(Schema::hasColumn('invoices', 'hmo_provider_id'));
        $this->assertFalse(Schema::hasColumn('invoices', 'hmo_covered_amount'));
        $this->assertFalse(Schema::hasColumn('digital_intakes', 'hmo_provider_name'));
        $this->assertFalse(Schema::hasColumn('digital_intakes', 'hmo_member_id'));
    }

    public function test_dispensing_page_and_checkout_support_cash_gcash_services_and_frames(): void
    {
        $receptionist = $this->createVerifiedStaff(User::ROLE_RECEPTIONIST);
        $patient = $this->createVerifiedPatient();

        $service = ClinicService::create([
            'name' => 'Comprehensive Eye Exam',
            'slug' => 'comprehensive-eye-exam-pos',
            'category' => 'clinical',
            'duration_minutes' => 30,
            'fee' => 850.00,
            'is_active' => true,
        ]);

        $frame = Frame::create([
            'sku' => 'MOA-TEST-001',
            'brand' => 'Aether',
            'model_name' => 'Komorebi',
            'category' => 'spectacle',
            'shape' => 'round',
            'material' => 'titanium',
            'color' => 'Bronze',
            'gender' => 'unisex',
            'eye_size' => 49,
            'bridge_size' => 20,
            'temple_length' => 142,
            'retail_price' => 4000.00,
            'stock_quantity' => 5,
            'reorder_threshold' => 2,
            'is_active' => true,
        ]);

        $page = $this->actingAs($receptionist)->get('/admin/dispensing');
        $page->assertOk();
        $page->assertDontSee('HMO / OPTICAL INSURANCE COVERAGE');
        $page->assertDontSee('Credit / Debit Card');
        $page->assertSee('Cash');
        $page->assertSee('GCash');
        $page->assertSee('Comprehensive Eye Exam');

        // Card and HMO payment methods must be rejected
        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'frame_id' => $frame->id,
            'payment_method' => 'card',
        ])->assertSessionHasErrors('payment_method');

        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'frame_id' => $frame->id,
            'payment_method' => 'hmo',
        ])->assertSessionHasErrors('payment_method');

        // Cash checkout includes mandatory consultation fee (1500) + service (850) + frame (4000) + specialty lens (6500) = 12850
        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'service_ids' => [$service->id],
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => '1.60 Blue-Shield Quoted',
            'custom_lens_price' => 6500.00,
            'payment_plan' => 'full',
            'payment_method' => 'cash',
            'cash_tendered' => 13500.00,
            'send_to_lab' => '1',
            'supplier_email' => 'edging@example.com',
            'lab_vendor' => 'In-House Edging',
            'lab_notes' => 'Edge and mount quoted lenses into selected frame.',
        ])->assertRedirect();

        $this->assertDatabaseHas('invoices', [
            'patient_id' => $patient->id,
            'subtotal' => 12850.00,
            'patient_payable_amount' => 12850.00,
            'total_paid' => 12850.00,
            'balance_due' => 0.00,
            'payment_method' => 'cash',
            'cash_tendered' => 13500.00,
            'cash_change' => 650.00,
            'payment_status' => Invoice::STATUS_PAID,
        ]);

        $this->assertSame(4, $frame->fresh()->stock_quantity);
        $this->assertDatabaseHas('lab_orders', [
            'patient_id' => $patient->id,
            'frame_id' => $frame->id,
            'optician_id' => $receptionist->id,
            'status' => LabOrder::STATUS_ORDERED,
        ]);
    }

    public function test_patient_booking_page_has_no_hmo_fields_and_hmo_routes_are_removed(): void
    {
        $patient = $this->createVerifiedPatient();
        $admin = $this->createVerifiedStaff(User::ROLE_ADMIN);

        $bookingPage = $this->actingAs($patient)->get('/appointments/create');
        $bookingPage->assertOk();
        $bookingPage->assertDontSee('HMO Insurance Provider');
        $bookingPage->assertDontSee('HMO Card / Member Number');

        $this->actingAs($admin)->post('/admin/billing/hmo', [
            'name' => 'Test HMO',
            'code' => 'TESTHMO',
        ])->assertNotFound();
    }

    public function test_receptionist_has_inventory_and_lab_permissions_while_optician_role_is_removed(): void
    {
        $receptionist = $this->createVerifiedStaff(User::ROLE_RECEPTIONIST);
        $optometrist = $this->createVerifiedStaff(User::ROLE_OPTOMETRIST);
        $admin = $this->createVerifiedStaff(User::ROLE_ADMIN);
        $patient = $this->createVerifiedPatient();

        // Admin creates frames; Receptionist cannot create catalog SKUs but can adjust stock (<= 5)
        $this->actingAs($receptionist)->post('/admin/dispensing/frames', [
            'sku' => 'MOA-REC-101',
            'brand' => 'Lumina',
            'model_name' => 'Slate',
            'category' => 'spectacle',
            'shape' => 'rectangular',
            'material' => 'acetate',
            'color' => 'Black',
            'gender' => 'unisex',
            'eye_size' => 52,
            'bridge_size' => 18,
            'temple_length' => 140,
            'retail_price' => 3200,
            'stock_quantity' => 6,
            'reorder_threshold' => 2,
        ])->assertForbidden();

        $this->actingAs($admin)->post('/admin/dispensing/frames', [
            'sku' => 'MOA-REC-101',
            'brand' => 'Lumina',
            'model_name' => 'Slate',
            'category' => 'spectacle',
            'shape' => 'rectangular',
            'material' => 'acetate',
            'color' => 'Black',
            'gender' => 'unisex',
            'eye_size' => 52,
            'bridge_size' => 18,
            'temple_length' => 140,
            'retail_price' => 3200,
            'stock_quantity' => 6,
            'reorder_threshold' => 2,
        ])->assertRedirect();

        $frame = Frame::where('sku', 'MOA-REC-101')->firstOrFail();

        $this->actingAs($receptionist)->patch("/admin/dispensing/frames/{$frame->id}/adjust", [
            'adjustment' => 5,
        ])->assertRedirect();

        $this->assertSame(11, $frame->fresh()->stock_quantity);

        $labOrder = LabOrder::create([
            'order_number' => 'LAB-TEST-001',
            'patient_id' => $patient->id,
            'frame_id' => $frame->id,
            'optician_id' => $receptionist->id,
            'lab_vendor' => 'In-House Edging',
            'status' => LabOrder::STATUS_ORDERED,
        ]);

        // Receptionist can view and update lab orders
        $this->actingAs($receptionist)->get('/admin/lab-orders')
            ->assertOk()
            ->assertSee('3. Delivered by Supplier')
            ->assertSee('4. Ready for Patient Pickup');
        $this->actingAs($receptionist)->patch("/admin/lab-orders/{$labOrder->id}/status", [
            'status' => LabOrder::STATUS_DELIVERED_BY_SUPPLIER,
        ])->assertRedirect();

        $this->assertSame(LabOrder::STATUS_DELIVERED_BY_SUPPLIER, $labOrder->fresh()->status);

        // Optometrist cannot manage inventory catalog stock, but CAN create & update lab orders
        $this->actingAs($optometrist)->post('/admin/dispensing/frames', [
            'sku' => 'MOA-OPT-999',
            'brand' => 'Test',
            'model_name' => 'Blocked',
            'category' => 'spectacle',
            'shape' => 'round',
            'material' => 'metal',
            'color' => 'Gold',
            'gender' => 'unisex',
            'eye_size' => 50,
            'bridge_size' => 18,
            'temple_length' => 140,
            'retail_price' => 2000,
            'stock_quantity' => 3,
            'reorder_threshold' => 1,
        ])->assertForbidden();

        $this->actingAs($optometrist)->patch("/admin/lab-orders/{$labOrder->id}/status", [
            'status' => LabOrder::STATUS_READY_FOR_PICKUP,
        ])->assertRedirect();

        $this->assertSame(LabOrder::STATUS_READY_FOR_PICKUP, $labOrder->fresh()->status);

        // Original Admin sees Admin role option and can add another Admin; non-original Admin cannot
        $originalAdmin = $this->createVerifiedStaff(User::ROLE_ADMIN, [
            'name' => 'Dr. MOA',
            'email' => User::ORIGINAL_ADMIN_EMAIL,
        ]);

        $originalStaffPage = $this->actingAs($originalAdmin)->get('/admin/staff');
        $originalStaffPage->assertOk();
        $originalStaffPage->assertDontSee('value="optician"', false);
        $originalStaffPage->assertSee('<option value="admin">', false);
        $originalStaffPage->assertDontSee('Owner / Admin');
        $originalStaffPage->assertDontSee('Optical Dispensing');
        $originalStaffPage->assertSee($originalAdmin->email);

        $this->actingAs($originalAdmin)->post('/admin/staff', [
            'name' => 'Co-Admin Account',
            'email' => 'coadmin@moa.test',
            'role' => User::ROLE_ADMIN,
            'password' => 'Password123!',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', [
            'email' => 'coadmin@moa.test',
            'role' => User::ROLE_ADMIN,
        ]);

        // Secondary Admin does NOT see Admin role option and cannot add/promote another Admin
        $secondaryStaffPage = $this->actingAs($admin)->get('/admin/staff');
        $secondaryStaffPage->assertOk();
        $secondaryStaffPage->assertDontSee('<option value="admin">', false);
        $secondaryStaffPage->assertDontSee('Owner / Admin');

        $this->actingAs($admin)->post('/admin/staff', [
            'name' => 'Rejected Optician',
            'email' => 'rejected.optician@moa.test',
            'role' => 'optician',
            'password' => 'Password123!',
        ])->assertSessionHasErrors('role');

        $this->actingAs($admin)->post('/admin/staff', [
            'name' => 'Rejected Secondary Admin',
            'email' => 'rejected.admin@moa.test',
            'role' => User::ROLE_ADMIN,
            'password' => 'Password123!',
        ])->assertSessionHasErrors('role');

        $this->actingAs($admin)->patch("/admin/staff/{$receptionist->id}", [
            'name' => $receptionist->name,
            'email' => $receptionist->email,
            'role' => User::ROLE_ADMIN,
        ])->assertSessionHasErrors('role');

        // Archiving disables login and clinic access while preserving account for restore
        $this->actingAs($originalAdmin)->patch("/admin/staff/{$optometrist->id}/archive")
            ->assertRedirect();

        $archivedOptometrist = $optometrist->fresh();
        $this->assertNotNull($archivedOptometrist->archived_at);
        $this->assertFalse($archivedOptometrist->isStaff());

        \Illuminate\Support\Facades\Auth::logout();

        $this->postJson('/auth/login', [
            'email' => $optometrist->email,
            'password' => 'password',
            'login_portal' => 'staff',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $staffWithArchived = $this->actingAs($originalAdmin)->get('/admin/staff');
        $staffWithArchived->assertOk()
            ->assertSee('Archived staff accounts (1)')
            ->assertSee('Restore Account');

        $this->actingAs($originalAdmin)->patch("/admin/staff/{$optometrist->id}/restore")
            ->assertRedirect();

        $restoredOptometrist = $optometrist->fresh();
        $this->assertNull($restoredOptometrist->archived_at);
        $this->assertTrue($restoredOptometrist->isStaff());
    }

    public function test_scheduling_and_queue_omit_exam_suites_and_room_inputs(): void
    {
        $optometrist = $this->createVerifiedStaff(User::ROLE_OPTOMETRIST);
        $receptionist = $this->createVerifiedStaff(User::ROLE_RECEPTIONIST);
        $patient = $this->createVerifiedPatient();

        $this->actingAs($receptionist)->get('/admin/scheduling')->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/consultations')->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/clinical')->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/staff')->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/profile')->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/audit-logs/export')->assertForbidden();

        // Optometrist cannot access Executive & Desk, Governance, Profile, or Audit Logs
        $this->actingAs($optometrist)->get('/admin')->assertForbidden();
        $this->actingAs($optometrist)->get('/admin/queue')->assertForbidden();
        $this->actingAs($optometrist)->get('/admin/live-queue')->assertForbidden();
        $this->actingAs($optometrist)->post('/admin/recalls/trigger')->assertForbidden();
        $this->actingAs($optometrist)->get('/admin/scheduling')->assertForbidden();
        $this->actingAs($optometrist)->post('/admin/scheduling/weekly-schedule')->assertForbidden();
        $this->actingAs($optometrist)->get('/admin/staff')->assertForbidden();
        $this->actingAs($optometrist)->get('/admin/profile')->assertForbidden();
        $this->actingAs($optometrist)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($optometrist)->get('/admin/audit-logs/export')->assertForbidden();

        // Receptionist retains read-only access to Prescriptions without Audit Logs or New EHR CTA
        $receptionistRxPage = $this->actingAs($receptionist)->get('/admin/prescriptions');
        $receptionistRxPage->assertOk()
            ->assertDontSee('New EHR Prescription')
            ->assertDontSee('Audit Logs');

        $receptionistDash = $this->actingAs($receptionist)->get('/admin');
        $receptionistDash->assertOk()
            ->assertDontSee('Live Audit Logs')
            ->assertDontSee('Recent Clinic Activity')
            ->assertDontSee('Full Audit Trail');

        $optometristPage = $this->actingAs($optometrist)->get('/admin/appointments/requests');
        $optometristPage->assertOk();
        $optometristPage->assertDontSee('Executive & Desk', false);
        $optometristPage->assertDontSee('Overview & KPIs', false);
        $optometristPage->assertDontSee('Front-Desk & Queue', false);
        $optometristPage->assertDontSee('Waiting Room Display');
        $optometristPage->assertDontSee('Governance', false);
        $optometristPage->assertDontSee('Master Scheduling', false);
        $optometristPage->assertDontSee('Staff & Admins', false);
        $optometristPage->assertDontSee('Audit Logs', false);
        $optometristPage->assertDontSee('My Profile', false);

        $admin = $this->createVerifiedStaff(User::ROLE_ADMIN);
        $schedulingPage = $this->actingAs($admin)->get('/admin/scheduling');
        $schedulingPage->assertOk();
        $schedulingPage->assertDontSee('Exam suites & diagnostic stations');
        $schedulingPage->assertDontSee('Room 1 - Comprehensive Refraction Suite');
        $schedulingPage->assertSeeInOrder(['Governance', 'Master Scheduling', 'Staff & Admins']);

        $queuePage = $this->actingAs($receptionist)->get('/admin/queue');
        $queuePage->assertOk();
        $queuePage->assertDontSee('Assigned Exam Room / Station');
        $queuePage->assertDontSee('name="assigned_room"', false);
        $queuePage->assertDontSee('Walk-in token generation');
        $queuePage->assertSee('Overview & KPIs', false)
            ->assertSee('Pending Requests')
            ->assertSee('Awaiting Arrivals')
            ->assertSee('Dispensing & POS', false)
            ->assertSee('Inventory & Stock', false)
            ->assertSee('Patient Records')
            ->assertSee('Prescriptions')
            ->assertDontSee('Audit Logs')
            ->assertDontSee('Clinical Modules')
            ->assertDontSee('EHR Clinical Exams')
            ->assertDontSee('Master Scheduling')
            ->assertDontSee('Staff & Admins', false)
            ->assertDontSee('My Profile');

        $service = ClinicService::create([
            'name' => 'Comprehensive Eye Exam',
            'slug' => 'comprehensive-eye-exam',
            'category' => 'clinical',
            'duration_minutes' => 30,
            'fee' => 850.00,
            'is_active' => true,
        ]);

        // Walk-in route is disabled; scheduled appointment check-in succeeds without room assignment
        $this->actingAs($receptionist)->post('/admin/queue/walk-in', [
            'patient_name' => 'Walk-in Patient',
            'service_id' => $service->id,
        ])->assertNotFound();

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'service_id' => $service->id,
            'service' => $service->name,
            'starts_at' => now()->addHour(),
            'duration_minutes' => 30,
            'status' => 'confirmed',
        ]);

        $this->actingAs($receptionist)->post("/admin/queue/check-in/{$appointment->id}")
            ->assertRedirect();

        $this->assertNull($appointment->fresh()->exam_room);

        $ticket = QueueTicket::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertNull($ticket->assigned_room);

        $this->actingAs($receptionist)->patch("/admin/queue/ticket/{$ticket->id}", [
            'status' => QueueTicket::STATUS_IN_CONSULTATION,
        ])->assertRedirect();

        $liveBoard = $this->actingAs($receptionist)->get('/admin/live-queue');
        $liveBoard->assertOk();
        $liveBoard->assertSee('Checkup Room');
        $liveBoard->assertDontSee('diagnostic suite');
    }

    public function test_billing_displays_operational_counts_without_revenue_cash_or_hmo(): void
    {
        $admin = $this->createVerifiedStaff(User::ROLE_ADMIN);
        $receptionist = $this->createVerifiedStaff(User::ROLE_RECEPTIONIST);
        $patient = $this->createVerifiedPatient();

        $invoice = Invoice::create([
            'invoice_number' => 'INV-BILL-001',
            'patient_id' => $patient->id,
            'subtotal' => 2500.00,
            'discount_amount' => 0.00,
            'patient_payable_amount' => 2500.00,
            'total_paid' => 2500.00,
            'payment_method' => 'card',
            'payment_status' => Invoice::STATUS_PAID,
            'created_by' => $receptionist->id,
        ]);

        $billingPage = $this->actingAs($admin)->get('/admin/billing');
        $billingPage->assertOk();
        $billingPage->assertDontSee("Today's Total Paid");
        $billingPage->assertDontSee('Cash Counter');
        $billingPage->assertDontSee('Card & Online');
        $billingPage->assertDontSee('HMO Allowance Covered');
        $billingPage->assertDontSee('HMO provider claims');
        $billingPage->assertSee('Paid Invoices Today');
        $billingPage->assertSee('Reconciled Today');
        $billingPage->assertSee('Unreconciled Invoices');
        $billingPage->assertSee('Refunded Invoices');

        $todayStats = $billingPage->viewData('todayStats');
        $this->assertSame([
            'paid_today_count' => 1,
            'reconciled_today_count' => 0,
            'unreconciled_count' => 1,
            'refunded_count' => 0,
            'pending_balance_count' => 0,
        ], $todayStats);

        $this->actingAs($receptionist)->post('/admin/billing/reconcile')->assertRedirect();
        $this->assertNotNull($invoice->fresh()->reconciled_at);

        // Receptionist cannot authorize refunds, Admin can
        $this->actingAs($receptionist)->post("/admin/billing/refund/{$invoice->id}", [
            'refund_reason' => 'Duplicate charge',
        ])->assertForbidden();

        $this->actingAs($admin)->post("/admin/billing/refund/{$invoice->id}", [
            'refund_reason' => 'Frame defect returned',
        ])->assertRedirect();

        $this->assertSame(Invoice::STATUS_REFUNDED, $invoice->fresh()->payment_status);
    }
}
