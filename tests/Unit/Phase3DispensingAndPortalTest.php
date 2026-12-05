<?php

namespace Tests\Unit;

use App\Models\ClinicService;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LensCatalog;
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
        $careServicesView->assertSee('45 Minutes');
        $careServicesView->assertSee('href="/register"', false);

        $welcomeView = $this->view('welcome');

        $welcomeView->assertSee('href="/care-services"', false);
        $welcomeView->assertSee('href="/register"', false);
        $welcomeView->assertDontSee('id="services"', false);
        $welcomeView->assertDontSee('data-open-booking', false);
        $welcomeView->assertDontSee('data-modal="booking"', false);
    }
}
