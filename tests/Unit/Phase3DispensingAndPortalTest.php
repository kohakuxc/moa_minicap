<?php

namespace Tests\Unit;

use App\Models\ClinicService;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LensCatalog;
use App\Models\User;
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
        $careServicesView->assertDontSee('45 Minutes');
        $careServicesView->assertSee('href="/register"', false);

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
            'activePrescriptions' => collect(),
            'recentInvoices' => new LengthAwarePaginator(collect(), 0, 10),
        ]);

        $dispensingView->assertSee('Services &amp; Frames POS', false);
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
            'matrix' => ['months_in_year' => 12, 'item_rows' => [], 'frame_tier_rows' => []],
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

        $schedulingView->assertSee('name="description"', false);
        $schedulingView->assertSee('Service Description');
        $schedulingView->assertDontSee('name="duration_minutes"', false);
        $schedulingView->assertDontSee('Slot Duration');
        $schedulingView->assertSee('Doctor availability &amp; hours', false);
        $schedulingView->assertSee('Holidays &amp; constantly closed dates', false);
        $schedulingView->assertSee('Save Weekly Schedule');
        $schedulingView->assertSee('Add Closed Date');

        \Illuminate\Support\Facades\Auth::logout();

        $emptyCareServicesView = $this->view('patient.care-services', [
            'user' => null,
            'services' => collect(),
        ]);

        $emptyCareServicesView->assertSee('Pediatric, Strabismus &amp; Vision Therapy', false);
        $emptyCareServicesView->assertSee('Myopia Control');
        $emptyCareServicesView->assertSee('Sports Vision');
        $emptyCareServicesView->assertDontSee('Frame styling');
    }
}
