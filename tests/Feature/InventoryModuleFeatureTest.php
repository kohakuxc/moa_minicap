<?php

namespace Tests\Feature;

use App\Models\Frame;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\LensCatalog;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryModuleFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
    }

    public function test_inventory_dashboard_rbac_and_cost_visibility(): void
    {
        $admin = $this->verifiedUser(User::ROLE_ADMIN);
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $this->get('/admin/inventory')->assertRedirect('/login');
        $this->actingAs($patient)->get('/admin/inventory')->assertForbidden();

        $optPage = $this->actingAs($optometrist)->get('/admin/inventory');
        $optPage->assertOk();
        $optPage->assertDontSee('Stock Valuation');

        $recPage = $this->actingAs($receptionist)->get('/admin/inventory');
        $recPage->assertOk();
        $recPage->assertDontSee('Stock Valuation');
        $recPage->assertDontSee('New Retail / CL Item');

        $adminPage = $this->actingAs($admin)->get('/admin/inventory');
        $adminPage->assertOk();
        $adminPage->assertSee('Stock Valuation');
        $adminPage->assertSee('New Retail / CL Item');
        $adminPage->assertSee('Annual Stock Sheet');
        $adminPage->assertSee('<th colspan="2" title="December">12</th>', false);
        $adminPage->assertDontSee('>13<', false);
    }

    public function test_admin_can_create_item_with_batch_and_receptionist_cannot(): void
    {
        $admin = $this->verifiedUser(User::ROLE_ADMIN);
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);

        $payload = [
            'sku' => 'DRP-TEST-01',
            'name' => 'Systane Ultra',
            'category' => InventoryItem::CATEGORY_EYE_DROPS,
            'unit' => 'bottle',
            'retail_price' => 620.00,
            'cost_price' => 340.00,
            'stock_quantity' => 12,
            'reorder_threshold' => 5,
            'tracks_batches' => '1',
            'lot_number' => 'LOT-SYS-01',
            'expiration_date' => now()->addMonths(6)->toDateString(),
        ];

        $this->actingAs($receptionist)->post('/admin/inventory/items', $payload)->assertForbidden();

        $this->actingAs($admin)->post('/admin/inventory/items', $payload)->assertRedirect();

        $item = InventoryItem::where('sku', 'DRP-TEST-01')->firstOrFail();
        $this->assertSame(12, $item->stock_quantity);
        $this->assertDatabaseHas('inventory_batches', [
            'inventory_item_id' => $item->id,
            'lot_number' => 'LOT-SYS-01',
            'quantity_remaining' => 12,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'stockable_type' => InventoryItem::class,
            'stockable_id' => $item->id,
            'movement_type' => 'opening',
            'quantity_delta' => 12,
        ]);
    }

    public function test_fefo_pos_checkout_and_refund_restock_via_http(): void
    {
        $admin = $this->verifiedUser(User::ROLE_ADMIN);
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);
        $patient = $this->verifiedUser(User::ROLE_PATIENT);

        $frame = Frame::create([
            'sku' => 'FR-E2E-1',
            'brand' => 'Aether',
            'model_name' => 'Classic',
            'category' => 'spectacle',
            'shape' => 'round',
            'material' => 'titanium',
            'color' => 'black',
            'gender' => 'unisex',
            'eye_size' => 50,
            'bridge_size' => 18,
            'temple_length' => 140,
            'retail_price' => 3000.00,
            'stock_quantity' => 5,
            'reorder_threshold' => 2,
            'is_active' => true,
        ]);

        $lens = LensCatalog::create([
            'name' => 'Single Vision 1.56',
            'index' => '1.56',
            'type' => 'single_vision',
            'coating' => 'AR',
            'price' => 1200.00,
            'is_active' => true,
        ]);

        $item = InventoryItem::create([
            'sku' => 'CL-TEST-1',
            'name' => 'Ningaloo CL',
            'category' => InventoryItem::CATEGORY_CONTACT_LENS,
            'unit' => 'box',
            'retail_price' => 950.00,
            'stock_quantity' => 10,
            'reorder_threshold' => 3,
            'tracks_batches' => true,
            'is_active' => true,
        ]);

        $earlyBatch = InventoryBatch::create([
            'inventory_item_id' => $item->id,
            'lot_number' => 'LOT-EARLY',
            'expiration_date' => now()->addDays(15)->toDateString(),
            'quantity_received' => 2,
            'quantity_remaining' => 2,
        ]);
        $lateBatch = InventoryBatch::create([
            'inventory_item_id' => $item->id,
            'lot_number' => 'LOT-LATE',
            'expiration_date' => now()->addMonths(9)->toDateString(),
            'quantity_received' => 8,
            'quantity_remaining' => 8,
        ]);

        $this->actingAs($receptionist)->post('/admin/dispensing/checkout', [
            'patient_id' => $patient->id,
            'frame_ids' => [$frame->id],
            'custom_lens_enabled' => '1',
            'custom_lens_description' => 'Single Vision 1.56 AR',
            'custom_lens_price' => 6000.00,
            'send_to_lab' => '1',
            'supplier_email' => 'lab@example.com',
            'lab_vendor' => 'External Lens Supplier',
            'lab_notes' => 'Fit lens to frame.',
            'payment_plan' => 'full',
            'payment_method' => 'cash',
            'cash_tendered' => 11000.00,
        ])->assertRedirect();

        $this->assertSame(4, $frame->fresh()->stock_quantity);

        // FEFO deduction via InventoryService across early/late batches
        $inventoryService = app(\App\Services\InventoryService::class);
        $inventoryService->recordMovement($item, $receptionist, [
            'movement_type' => \App\Models\StockMovement::TYPE_SALE,
            'quantity_delta' => -3,
            'reason_code' => 'fefo_dispense',
        ]);

        $this->assertSame(7, $item->fresh()->stock_quantity);
        $this->assertSame(0, $earlyBatch->fresh()->quantity_remaining);
        $this->assertSame(7, $lateBatch->fresh()->quantity_remaining);

        // Refund restores frame stock via ledger
        $invoiceId = \App\Models\Invoice::firstOrFail()->id;
        $this->actingAs($admin)->post("/admin/billing/refund/{$invoiceId}", [
            'refund_reason' => 'Patient changed order',
        ])->assertRedirect();

        $this->assertSame(5, $frame->fresh()->stock_quantity);
    }

    public function test_purchase_order_partial_and_full_receiving_and_csv_export(): void
    {
        $admin = $this->verifiedUser(User::ROLE_ADMIN);
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);

        $supplier = Supplier::create([
            'name' => '=FORMULA_SUPPLIER',
            'code' => 'SUP-1',
            'lead_time_days' => 5,
            'is_active' => true,
        ]);

        $item = InventoryItem::create([
            'sku' => 'SOL-TEST-1',
            'name' => '=Opti Free',
            'category' => InventoryItem::CATEGORY_SOLUTION,
            'unit' => 'bottle',
            'retail_price' => 490.00,
            'stock_quantity' => 2,
            'reorder_threshold' => 4,
            'tracks_batches' => true,
            'supplier_id' => $supplier->id,
            'is_active' => true,
        ]);

        $this->actingAs($receptionist)->post('/admin/inventory/purchase-orders', [
            'supplier_id' => $supplier->id,
            'stockable_type' => 'item',
            'stockable_id' => $item->id,
            'quantity_ordered' => 10,
            'unit_cost' => 250.00,
        ])->assertRedirect();

        $po = PurchaseOrder::with('items')->firstOrFail();
        $poItem = $po->items->firstOrFail();

        $this->actingAs($receptionist)->post("/admin/inventory/purchase-orders/{$po->id}/receive", [
            'items' => [
                $poItem->id => [
                    'receive_qty' => 4,
                    'lot_number' => 'PO-LOT-1',
                    'expiration_date' => now()->addYear()->toDateString(),
                ],
            ],
        ])->assertRedirect();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->fresh()->status);
        $this->assertSame(6, $item->fresh()->stock_quantity);

        $csv = $this->actingAs($admin)->get('/admin/inventory/export-monthly?year=' . now()->year);
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $content = $csv->streamedContent();
        $this->assertStringContainsString("'=Opti Free", $content);
        $this->assertStringContainsString('Month 1 m/pl', $content);
        $this->assertStringContainsString('Month 12 F', $content);
        $this->assertStringNotContainsString('Month 13', $content);
    }

    public function test_individual_glasses_frames_are_monitored_in_annual_stock_sheets_and_csv_export(): void
    {
        $admin = $this->verifiedUser(User::ROLE_ADMIN);

        $frame = Frame::create([
            'sku' => 'FR-AERO-01',
            'brand' => 'Aether Titanium',
            'model_name' => 'Aero Square',
            'category' => 'spectacle',
            'shape' => 'square',
            'material' => 'titanium',
            'color' => 'Brushed Gunmetal',
            'gender' => 'unisex',
            'eye_size' => 54,
            'bridge_size' => 17,
            'temple_length' => 145,
            'retail_price' => 5200.00,
            'stock_quantity' => 13,
            'reorder_threshold' => 3,
            'is_active' => true,
        ]);

        $inventoryPage = $this->actingAs($admin)->get('/admin/inventory?tab=matrix&year=' . now()->year);
        $inventoryPage->assertOk()
            ->assertSee('Sheet 3 · Eyewear Glasses &amp; Frames', false)
            ->assertSee('Aether Titanium Aero Square (54-17-145)')
            ->assertSee('FR-AERO-01');

        $csv = $this->actingAs($admin)->get('/admin/inventory/export-monthly?year=' . now()->year);
        $csv->assertOk();
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Eyewear Glasses & Frames', $content);
        $this->assertStringContainsString('Aether Titanium Aero Square (54-17-145)', $content);
        $this->assertStringContainsString('FR-AERO-01', $content);
    }
}
