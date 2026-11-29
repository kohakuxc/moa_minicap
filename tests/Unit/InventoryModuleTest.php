<?php

namespace Tests\Unit;

use App\Models\Frame;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\User;
use App\Policies\InventoryPolicy;
use App\Services\InventoryService;
use Tests\TestCase;

class InventoryModuleTest extends TestCase
{
    public function test_frame_price_tier_resolution_matches_clinic_sheet(): void
    {
        $exact = new Frame(['retail_price' => 3000.00, 'category' => 'spectacle', 'gender' => 'unisex']);
        $this->assertSame('P3,000.00', $exact->resolvedPriceTierLabel());

        $rounded = new Frame(['retail_price' => 4850.00, 'category' => 'spectacle', 'gender' => 'unisex']);
        $this->assertSame('P4,500.00', $rounded->resolvedPriceTierLabel());

        $kids = new Frame(['retail_price' => 1500.00, 'category' => 'kids', 'gender' => 'kids']);
        $this->assertSame('Kids Frames', $kids->resolvedPriceTierLabel());

        $sunglasses = new Frame(['retail_price' => 6400.00, 'category' => 'sunglasses', 'gender' => 'unisex']);
        $this->assertSame('RB Sunglasses', $sunglasses->resolvedPriceTierLabel());

        $custom = new Frame(['retail_price' => 2500.00, 'category' => 'spectacle', 'price_tier_label' => 'Sports Goggles']);
        $this->assertSame('Sports Goggles', $custom->resolvedPriceTierLabel());
    }

    public function test_granular_inventory_policy_rbac_separation(): void
    {
        $policy = new InventoryPolicy();

        $admin = new User(['role' => User::ROLE_ADMIN]);
        $receptionist = new User(['role' => User::ROLE_RECEPTIONIST]);
        $optometrist = new User(['role' => User::ROLE_OPTOMETRIST]);
        $patient = new User(['role' => User::ROLE_PATIENT]);

        // View catalog
        $this->assertTrue($policy->viewAny($admin));
        $this->assertTrue($policy->viewAny($receptionist));
        $this->assertTrue($policy->viewAny($optometrist));
        $this->assertFalse($policy->viewAny($patient));

        // Cost & margin visibility: Admin only
        $this->assertTrue($policy->viewCosts($admin));
        $this->assertFalse($policy->viewCosts($receptionist));
        $this->assertFalse($policy->viewCosts($optometrist));

        // Day-to-day receiving/POS: Receptionist + Admin
        $this->assertTrue($policy->manage($admin));
        $this->assertTrue($policy->manage($receptionist));
        $this->assertFalse($policy->manage($optometrist));

        // Catalog edits, pricing & large adjustment approvals: Admin only
        $this->assertTrue($policy->manageCatalog($admin));
        $this->assertFalse($policy->manageCatalog($receptionist));
        $this->assertTrue($policy->approveAdjustment($admin));
        $this->assertFalse($policy->approveAdjustment($receptionist));
    }

    public function test_inventory_batch_expiration_helpers(): void
    {
        $expired = new InventoryBatch(['expiration_date' => now()->subDays(2)]);
        $this->assertTrue($expired->isExpired());
        $this->assertFalse($expired->isExpiringSoon(60));

        $soon = new InventoryBatch(['expiration_date' => now()->addDays(15)]);
        $this->assertFalse($soon->isExpired());
        $this->assertTrue($soon->isExpiringSoon(60));

        $healthy = new InventoryBatch(['expiration_date' => now()->addMonths(8)]);
        $this->assertFalse($healthy->isExpired());
        $this->assertFalse($healthy->isExpiringSoon(60));
    }

    public function test_inventory_item_available_stock_respects_reservations(): void
    {
        $item = new InventoryItem([
            'stock_quantity' => 12,
            'reserved_quantity' => 4,
            'reorder_threshold' => 8,
        ]);

        $this->assertSame(8, $item->availableStock());
        $this->assertTrue($item->isLowStock());
    }

    public function test_csv_formula_injection_sanitization(): void
    {
        $service = new InventoryService();

        $this->assertSame("'=SUM(A1:A2)", $service->sanitizeCsvCell('=SUM(A1:A2)'));
        $this->assertSame("'+cmd|' /C calc'!A0", $service->sanitizeCsvCell("+cmd|' /C calc'!A0"));
        $this->assertSame("'-4", $service->sanitizeCsvCell('-4'));
        $this->assertSame("'@HYPERLINK", $service->sanitizeCsvCell('@HYPERLINK'));
        $this->assertSame('Systane Ultra', $service->sanitizeCsvCell('Systane Ultra'));
    }
}
