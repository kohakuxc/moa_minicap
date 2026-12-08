<?php

namespace Tests\Unit;

use App\Models\ClinicService;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\LabOrder;
use App\Models\LensCatalog;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\GlassesReadyForPickupNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class Phase3DispensingAndPortalTest extends TestCase
{
    public function test_dispensing_subtotal_calculation(): void
    {
        $frame = new Frame([
            'brand' => 'Aether Titanium',
            'retail_price' => 4850.00,
        ]);

        $lens = new LensCatalog([
            'name' => '1.60 Blue-Shield',
            'price' => 2400.00,
        ]);

        $subtotal = (float) $frame->retail_price + (float) $lens->price;
        $this->assertEquals(7250.00, $subtotal);
    }

    public function test_lab_order_statuses_and_flow(): void
    {
        $this->assertSame('ordered', LabOrder::STATUS_ORDERED);
        $this->assertSame('in_edging_coating', LabOrder::STATUS_IN_EDGING_COATING);
        $this->assertSame('delivered_by_supplier', LabOrder::STATUS_DELIVERED_BY_SUPPLIER);
        $this->assertSame('quality_check', LabOrder::STATUS_QUALITY_CHECK);
        $this->assertSame('ready_for_pickup', LabOrder::STATUS_READY_FOR_PICKUP);
        $this->assertSame('dispensed', LabOrder::STATUS_DISPENSED);
        $this->assertSame('cancelled', LabOrder::STATUS_CANCELLED);
    }

    public function test_invoice_statuses(): void
    {
        $this->assertSame('unpaid', Invoice::STATUS_UNPAID);
        $this->assertSame('partially_paid', Invoice::STATUS_PARTIALLY_PAID);
        $this->assertSame('paid', Invoice::STATUS_PAID);
        $this->assertSame('refunded', Invoice::STATUS_REFUNDED);
    }

    public function test_eyewear_catalog_is_public_and_reserve_try_on_route_is_removed(): void
    {
        $this->assertTrue(Route::has('patient.eyewear'));
        $this->assertFalse(Route::has('patient.eyewear.reserve'));
        $this->assertFalse(class_exists(\App\Models\TryOnReservation::class));

        $eyewearRoute = Route::getRoutes()->getByName('patient.eyewear');
        $this->assertNotNull($eyewearRoute);
        $this->assertNotContains('auth', $eyewearRoute->gatherMiddleware());
    }

    public function test_eyewear_catalog_view_renders_preview_modal_for_guests_without_reserve_try_on(): void
    {
        $frame = new Frame([
            'brand' => 'Aether Titanium',
            'model_name' => 'Aero Square',
            'category' => 'spectacle',
            'shape' => 'rectangular',
            'material' => 'titanium',
            'color' => 'Brushed Gunmetal',
            'gender' => 'unisex',
            'eye_size' => 54,
            'bridge_size' => 17,
            'temple_length' => 145,
            'retail_price' => 5200.00,
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
            'reorder_threshold' => 4,
            'image_url' => '/asset/img/prescription.png',
        ]);

        $paginator = new LengthAwarePaginator(collect([$frame]), 1, 9);

        $view = $this->view('patient.eyewear', [
            'user' => null,
            'frames' => $paginator,
            'filters' => [],
        ]);

        $view->assertSee('Aero Square');
        $view->assertSee('Preview');
        $view->assertSee('data-frame-preview-modal', false);
        $view->assertSee('Available in Clinic');
        $view->assertDontSee('Reserve Try-On');
        $view->assertDontSee('Held for You');
    }

    public function test_care_services_route_is_public_and_guest_booking_directs_to_register(): void
    {
        $this->assertTrue(Route::has('patient.care-services'));

        $servicesRoute = Route::getRoutes()->getByName('patient.care-services');
        $this->assertNotNull($servicesRoute);
        $this->assertNotContains('auth', $servicesRoute->gatherMiddleware());

        $service = new ClinicService([
            'name' => 'Comprehensive Eye Exam',
            'description' => 'Full refraction and ocular health evaluation.',
            'duration_minutes' => 45,
            'fee' => 850.00,
            'is_active' => true,
        ]);
        $service->id = 1;

        $careServicesView = $this->view('patient.care-services', [
            'user' => null,
            'services' => collect([$service]),
        ]);

        $careServicesView->assertSee('Comprehensive Eye Exam');
        $careServicesView->assertSee('Doctor / Consultation Fee');
        $careServicesView->assertSee('₱1,500.00');
        $careServicesView->assertDontSee('850.00');
        $careServicesView->assertDontSee('45 Minutes');
        $careServicesView->assertSee('href="/register"', false);
        $careServicesView->assertSee('Book an appointment <span>↗</span>', false);

        $welcomeView = $this->view('welcome');

        $welcomeView->assertSee('href="/care-services"', false);
        $welcomeView->assertSee('href="/register"', false);
        $welcomeView->assertDontSee('id="services"', false);
        $welcomeView->assertDontSee('data-open-booking', false);
        $welcomeView->assertDontSee('data-modal="booking"', false);
    }

    public function test_optical_frames_stock_is_moved_from_dispensing_to_inventory(): void
    {
        $this->withViewErrors([]);

        $admin = new User([
            'name' => 'Clinic Admin',
            'email' => 'admin@moaclinic.test',
            'role' => User::ROLE_ADMIN,
        ]);
        $admin->id = 1;

        $frame = new Frame([
            'sku' => 'MOA-AT-002',
            'brand' => 'Aether Titanium',
            'model_name' => 'Aero Square',
            'category' => 'spectacle',
            'shape' => 'rectangular',
            'material' => 'titanium',
            'color' => 'Brushed Gunmetal',
            'gender' => 'unisex',
            'eye_size' => 54,
            'bridge_size' => 17,
            'temple_length' => 145,
            'retail_price' => 5200.00,
            'stock_quantity' => 13,
            'reserved_quantity' => 0,
            'reorder_threshold' => 4,
        ]);
        $frame->id = 1;

        $dispensingView = $this->actingAs($admin)->view('admin.dispensing', [
            'selectedPatient' => null,
            'patients' => collect(),
            'services' => collect(),
            'frames' => collect([$frame]),
            'suppliers' => collect(),
            'dispensingQueue' => collect(),
            'activePrescriptions' => collect(),
            'recentInvoices' => new LengthAwarePaginator(collect(), 0, 10),
        ]);

        $dispensingView->assertSee('Services &amp; Frames POS', false);
        $dispensingView->assertSee('range=today', false);
        $dispensingView->assertSee('Doctor / Consultation Fee');
        $dispensingView->assertSee('Required');
        $dispensingView->assertDontSee('name="include_consultation_fee"', false);
        $dispensingView->assertSee('50% Down-Payment (Half Now)');
        $dispensingView->assertSee('Order Specialty Prescription Lens from Supplier');
        $dispensingView->assertSee('Starts at ₱6,000.00+');
        $dispensingView->assertSee('Supplier Email (Direct Request)');
        $dispensingView->assertSee('₱1,500.00');
        $dispensingView->assertSee('id="pos_validation_modal"', false);
        $dispensingView->assertSee('id="pos_confirm_modal"', false);
        $dispensingView->assertSee('Please fill all boxes');
        $dispensingView->assertSee('Fill Missing Boxes');
        $dispensingView->assertSee('Confirm all details');
        $dispensingView->assertSee('GCash Reference Number (Numbers Only)');
        $dispensingView->assertSee('pattern="[0-9]*"', false);
        $dispensingView->assertDontSee("document.getElementById('gcash_sender_name_input').value =", false);
        $dispensingView->assertDontSee("document.getElementById('gcash_sender_number_input').value =", false);
        $dispensingView->assertSee('Recent optical &amp; service invoices', false);
        $dispensingView->assertDontSee('Optical frames stock');

        $inventoryView = $this->actingAs($admin)->view('admin.inventory', [
            'year' => 2026,
            'search' => '',
            'categoryFilter' => '',
            'frames' => collect([$frame]),
            'items' => collect(),
            'batches' => collect(),
            'expiredBatches' => collect(),
            'expiringSoonBatches' => collect(),
            'lowStockCount' => 0,
            'suppliers' => collect(),
            'purchaseOrders' => collect(),
            'recentMovements' => collect(),
            'matrix' => ['months_in_year' => 12, 'item_rows' => [], 'frame_tier_rows' => [], 'frame_rows' => []],
            'canViewCosts' => false,
            'canManageCatalog' => false,
            'canApproveAdjustments' => false,
            'valuation' => null,
            'activeTab' => 'frames',
        ]);

        $inventoryView->assertSee('Optical Frames Stock (1)');
        $inventoryView->assertSee('Optical frames stock');
        $inventoryView->assertSee('Aero Square');
        $inventoryView->assertSee('13 in stock');
    }

    public function test_appointment_create_renders_hoverable_service_dropdown_with_details(): void
    {
        $service = new ClinicService([
            'name' => 'Myopia Control',
            'category' => 'clinical',
            'duration_minutes' => 30,
            'fee' => 1500.00,
            'description' => 'Evidence-based myopia progression management and monitoring for children and young adults.',
            'is_active' => true,
        ]);
        $service->id = 2;

        $view = $this->view('patient.appointments._service-picker', [
            'services' => collect([$service]),
        ]);

        $view->assertSee('data-service-picker', false);
        $view->assertSee('data-service-option', false);
        $view->assertSee('data-service-detail', false);
        $view->assertSee('Myopia Control');
        $view->assertSee('Doctor / Consultation Fee:');
        $view->assertSee('₱1,500.00');
        $view->assertDontSee('Myopia Control — ₱1,500.00');
        $view->assertDontSee('30 min');
        $view->assertSee('Evidence-based myopia progression management and monitoring for children and young adults.');
    }

    public function test_scheduling_form_has_description_field_and_care_services_fallback_matches_current_services(): void
    {
        $this->withViewErrors([]);

        $admin = new User([
            'name' => 'Clinic Admin',
            'email' => 'admin@moaclinic.test',
            'role' => User::ROLE_ADMIN,
        ]);
        $admin->id = 1;

        $schedulingView = $this->actingAs($admin)->view('admin.scheduling', [
            'doctors' => collect(),
            'selectedDoctor' => null,
            'weeklySchedule' => \App\Support\BookingRules::defaultWeeklySchedule(),
            'closedDates' => collect(),
            'availabilities' => collect(),
            'leaveBlocks' => collect(),
            'services' => collect(),
        ]);

        $schedulingView->assertSee('name="consultation_fee"', false);
        $schedulingView->assertSee('Save Consultation Fee');
        $schedulingView->assertDontSee('name="fee"', false);
        $schedulingView->assertDontSee('Consultation Fee</th>', false);
        $schedulingView->assertSee('name="description"', false);
        $schedulingView->assertSee('Service Description');
        $schedulingView->assertDontSee('name="duration_minutes"', false);
        $schedulingView->assertDontSee('Slot Duration');
        $schedulingView->assertSee('Doctor availability &amp; hours', false);
        $schedulingView->assertSee('Holidays &amp; constantly closed dates', false);
        $schedulingView->assertSee('Save Weekly Schedule');
        $schedulingView->assertSee('Add Closed Date');
        $schedulingView->assertSee('data-form-guard', false);
        $schedulingView->assertSee('id="shared_form_validation_modal"', false);
        $schedulingView->assertSee('id="shared_form_confirm_modal"', false);

        \Illuminate\Support\Facades\Auth::logout();

        $emptyCareServicesView = $this->view('patient.care-services', [
            'user' => null,
            'services' => collect(),
        ]);

        $emptyCareServicesView->assertSee('Pediatric, Strabismus &amp; Vision Therapy', false);
        $emptyCareServicesView->assertSee('Myopia Control');
        $emptyCareServicesView->assertSee('Sports Vision');
        $emptyCareServicesView->assertDontSee('Frame styling');

        $staffView = $this->actingAs($admin)->view('admin.staff', [
            'staffMembers' => collect(),
            'stats' => [
                'total_staff' => 0,
                'total_admins' => 0,
                'total_clinical' => 0,
                'total_reception' => 0,
            ],
            'currentUser' => $admin,
        ]);

        $staffView->assertSee('Optometrist (Consultations, Clinical EHR, Examinations, Rx)');
        $staffView->assertDontSee('Doctor (Consultations');
        $staffView->assertDontSee('value="doctor"', false);
        $staffView->assertDontSee('<option value="admin">', false);
        $staffView->assertDontSee('Owner / Admin');
        $staffView->assertSee('id="archive-staff-modal"', false);
        $staffView->assertSee('id="restore-staff-modal"', false);
        $staffView->assertSee('Archive this staff account?');
        $staffView->assertDontSee('id="revoke-staff-modal"', false);

        $originalAdmin = new User([
            'name' => 'Dr. MOA',
            'email' => User::ORIGINAL_ADMIN_EMAIL,
            'role' => User::ROLE_ADMIN,
        ]);
        $originalAdmin->id = 100;

        $originalStaffView = $this->actingAs($originalAdmin)->view('admin.staff', [
            'staffMembers' => collect([$originalAdmin]),
            'stats' => [
                'total_staff' => 1,
                'total_admins' => 1,
                'total_clinical' => 0,
                'total_reception' => 0,
            ],
            'currentUser' => $originalAdmin,
        ]);

        $originalStaffView->assertSee('<option value="admin">Admin', false);
        $originalStaffView->assertDontSee('Owner / Admin');
    }

    public function test_downpayment_balance_pickup_notification_and_supplier_email_render_cleanly(): void
    {
        $this->withViewErrors([]);

        $optometrist = new User([
            'name' => 'Dr. MOA Optometrist',
            'email' => 'optometrist@moaclinic.test',
            'role' => User::ROLE_OPTOMETRIST,
        ]);
        $optometrist->id = 10;

        $patient = new User([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'role' => User::ROLE_PATIENT,
        ]);
        $patient->id = 11;

        $supplier = new Supplier([
            'name' => 'Essilor Specialty Lab',
            'email' => 'orders@essilor.test',
            'contact_person' => 'Lab Desk',
        ]);
        $supplier->id = 3;

        $frame = new Frame([
            'sku' => 'MOA-2000',
            'brand' => 'Aether',
            'model_name' => 'Kuro',
            'color' => 'black',
            'eye_size' => 52,
            'bridge_size' => 18,
            'temple_length' => 142,
            'retail_price' => 2500.00,
        ]);
        $frame->id = 4;

        $invoice = new Invoice([
            'invoice_number' => 'INV-20261206-DP001',
            'subtotal' => 10000.00,
            'patient_payable_amount' => 10000.00,
            'total_paid' => 5000.00,
            'balance_due' => 5000.00,
            'payment_method' => Invoice::METHOD_CASH,
            'payment_status' => Invoice::STATUS_PARTIALLY_PAID,
        ]);
        $invoice->id = 20;
        $invoice->created_at = now();
        $invoice->setRelation('patient', $patient);
        $invoice->setRelation('items', collect());
        $invoice->setRelation('creator', $optometrist);

        $downPayment = new InvoicePayment([
            'installment_type' => InvoicePayment::TYPE_DOWN_PAYMENT,
            'amount' => 5000.00,
            'payment_method' => Invoice::METHOD_CASH,
            'paid_at' => now(),
        ]);
        $this->assertSame('50% Down-Payment', $downPayment->installmentLabel());

        $invoice->setRelation('payments', collect([$downPayment]));
        $this->assertTrue($invoice->isPartiallyPaid());
        $this->assertSame(5000.0, $invoice->remainingBalance());

        $order = new LabOrder([
            'order_number' => 'LAB-20261206-ABCD',
            'lab_vendor' => 'Essilor Specialty Lab',
            'supplier_email' => 'orders@essilor.test',
            'status' => LabOrder::STATUS_READY_FOR_PICKUP,
            'lab_notes' => 'Quoted Lens: 1.67 High-Index AR (₱6,000)',
            'estimated_completion_date' => now()->addDays(3),
        ]);
        $order->id = 30;
        $order->created_at = now();
        $order->setRelation('patient', $patient);
        $order->setRelation('optician', $optometrist);
        $order->setRelation('supplier', $supplier);
        $order->setRelation('frame', $frame);
        $order->setRelation('invoices', collect([$invoice]));

        $invoice->setRelation('labOrder', $order);

        $pickupNotification = new GlassesReadyForPickupNotification($order, 5000.00, $invoice->invoice_number);
        $payload = $pickupNotification->toArray($patient);
        $this->assertSame('Glasses Ready for Pickup', $payload['title']);
        $this->assertStringContainsString('5,000.00', $payload['message']);

        $supplierEmailView = $this->view('emails.supplier-lab-order', ['labOrder' => $order]);
        $supplierEmailView->assertSee('LAB-20261206-ABCD');
        $supplierEmailView->assertSee('Aether Kuro');
        $supplierEmailView->assertSee('1.67 High-Index AR');

        $billingView = $this->actingAs($optometrist)->view('admin.billing', [
            'invoices' => new LengthAwarePaginator(collect([$invoice]), 1, 12),
            'methodFilter' => '',
            'search' => '',
            'todayStats' => [
                'paid_today_count' => 0,
                'reconciled_today_count' => 0,
                'unreconciled_count' => 0,
                'refunded_count' => 0,
                'pending_balance_count' => 1,
            ],
        ]);
        $billingView->assertSee('Collect Remaining Balance (₱5,000.00)');
        $billingView->assertSee('50% Down-Payment');
        $billingView->assertSee('data-form-guard', false);
        $billingView->assertSee('id="shared_form_validation_modal"', false);
        $billingView->assertSee('id="shared_form_confirm_modal"', false);

        $labView = $this->actingAs($optometrist)->view('admin.lab-orders', [
            'orders' => new LengthAwarePaginator(collect([$order]), 1, 15),
            'pipelineCounts' => [
                'ordered' => 0,
                'in_edging_coating' => 0,
                'delivered_by_supplier' => 0,
                'ready_for_pickup' => 1,
                'dispensed' => 0,
            ],
            'selectedStatus' => null,
        ]);
        $labView->assertSee('Email Supplier');
        $labView->assertSee('3. Delivered by Supplier');
        $labView->assertSee('4. Ready for Patient Pickup');
        $labView->assertSee('Balance Due on Pickup: ₱5,000.00');

        \Illuminate\Support\Facades\Auth::logout();

        $registerView = $this->withViewErrors([])->view('auth.register');
        $registerView->assertSee('id="shared_form_validation_modal"', false);
        $registerView->assertSee('id="shared_form_confirm_modal"', false);
        $registerView->assertSee('Confirm your account details');

        $rxPrintView = $this->view('patient.prescriptions.print', [
            'user' => $patient,
            'patient' => $patient,
            'prescription' => new \App\Models\Prescription([
                'id' => 1,
                'rx_type' => 'spectacle',
                'issued_at' => now(),
                'pd' => 63.0,
            ]),
            'odPrescription' => null,
            'osPrescription' => null,
        ]);
        $rxPrintView->assertSee('Dancing+Script', false);
        $rxPrintView->assertSee("font-family: 'Dancing Script'", false);
        $rxPrintView->assertSeeInOrder(['<div class="seal-signature-line">', 'Dr. Manuelo O. Andot', '<div class="seal-doctor-name">', 'Dr. MOA'], false);

        $drMoaRx = new \App\Models\Prescription([
            'id' => 2,
            'rx_type' => 'spectacle',
            'issued_at' => now(),
            'pd' => 63.0,
        ]);
        $drMoaRx->setRelation('doctor', new User(['name' => 'Dr. MOA', 'role' => User::ROLE_OPTOMETRIST]));

        $drMoaPrintView = $this->view('patient.prescriptions.print', [
            'user' => $patient,
            'patient' => $patient,
            'prescription' => $drMoaRx,
            'odPrescription' => null,
            'osPrescription' => null,
        ]);
        $drMoaPrintView->assertSeeInOrder(['<div class="seal-signature-line">', 'Dr. Manuelo O. Andot', '<div class="seal-doctor-name">', 'Dr. MOA'], false);
    }
}
