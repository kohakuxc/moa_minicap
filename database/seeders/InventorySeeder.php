<?php

namespace Database\Seeders;

use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $alcon = Supplier::updateOrCreate(['code' => 'SUP-ALCON'], [
            'name' => 'Alcon Ophthalmic Distribution',
            'contact_person' => 'Marco Santos',
            'email' => 'orders@alcon-dist.local',
            'phone' => '0917-555-0140',
            'payment_terms' => 'Net 30',
            'lead_time_days' => 5,
            'is_active' => true,
        ]);

        $cooper = Supplier::updateOrCreate(['code' => 'SUP-CV'], [
            'name' => 'CooperVision & CL Supply',
            'contact_person' => 'Leah Reyes',
            'email' => 'supply@cooper-dist.local',
            'phone' => '0917-555-0141',
            'payment_terms' => 'Net 30',
            'lead_time_days' => 7,
            'is_active' => true,
        ]);

        $opticalSupply = Supplier::updateOrCreate(['code' => 'SUP-OPT'], [
            'name' => 'Manila Optical Accessories Hub',
            'contact_person' => 'Dennis Lim',
            'email' => 'sales@opticalhub.local',
            'phone' => '0917-555-0142',
            'payment_terms' => 'COD / Net 15',
            'lead_time_days' => 3,
            'is_active' => true,
        ]);

        $items = [
            // Contact Lenses
            ['sku' => 'CL-NINGALOO', 'name' => 'Ningaloo CL', 'category' => InventoryItem::CATEGORY_CONTACT_LENS, 'unit' => 'box', 'retail_price' => 950.00, 'cost_price' => 520.00, 'stock_quantity' => 20, 'reorder_threshold' => 5, 'tracks_batches' => true, 'supplier_id' => $cooper->id],
            ['sku' => 'CL-COOPERV', 'name' => 'Cooper V CL', 'category' => InventoryItem::CATEGORY_CONTACT_LENS, 'unit' => 'box', 'retail_price' => 1150.00, 'cost_price' => 640.00, 'stock_quantity' => 0, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $cooper->id],
            ['sku' => 'CL-FRESHLOOK', 'name' => 'Freshlook CL', 'category' => InventoryItem::CATEGORY_CONTACT_LENS, 'unit' => 'box', 'retail_price' => 980.00, 'cost_price' => 540.00, 'stock_quantity' => 0, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'CL-AIROPTIX', 'name' => 'Air Optix CL', 'category' => InventoryItem::CATEGORY_CONTACT_LENS, 'unit' => 'box', 'retail_price' => 1450.00, 'cost_price' => 820.00, 'stock_quantity' => 0, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $alcon->id],

            // Eye Drops & Supplements
            ['sku' => 'DRP-LUTAX-BOX', 'name' => 'Lutax Box', 'category' => InventoryItem::CATEGORY_EYE_DROPS, 'unit' => 'box', 'retail_price' => 1350.00, 'cost_price' => 780.00, 'stock_quantity' => 0, 'reorder_threshold' => 3, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'DRP-LUTAX-PAD', 'name' => 'Lutax Pad', 'category' => InventoryItem::CATEGORY_EYE_DROPS, 'unit' => 'pack', 'retail_price' => 450.00, 'cost_price' => 240.00, 'stock_quantity' => 0, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'DRP-SANCOBA', 'name' => 'Sancoba', 'category' => InventoryItem::CATEGORY_EYE_DROPS, 'unit' => 'bottle', 'retail_price' => 380.00, 'cost_price' => 210.00, 'stock_quantity' => 0, 'reorder_threshold' => 5, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'DRP-SYSTANE-ULT', 'name' => 'Systane Ultra', 'category' => InventoryItem::CATEGORY_EYE_DROPS, 'unit' => 'bottle', 'retail_price' => 620.00, 'cost_price' => 340.00, 'stock_quantity' => 8, 'reorder_threshold' => 5, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'DRP-SYSTANE-BAL', 'name' => 'Systane Balance', 'category' => InventoryItem::CATEGORY_EYE_DROPS, 'unit' => 'bottle', 'retail_price' => 680.00, 'cost_price' => 380.00, 'stock_quantity' => 0, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'DRP-HYDRELO', 'name' => 'Hydrelo', 'category' => InventoryItem::CATEGORY_EYE_DROPS, 'unit' => 'bottle', 'retail_price' => 590.00, 'cost_price' => 310.00, 'stock_quantity' => 0, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'DRP-OPTIVE-FUS', 'name' => 'Optive Fusion', 'category' => InventoryItem::CATEGORY_EYE_DROPS, 'unit' => 'bottle', 'retail_price' => 650.00, 'cost_price' => 360.00, 'stock_quantity' => 0, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $alcon->id],

            // Solutions & Lens Care
            ['sku' => 'SOL-OPTIFREE', 'name' => 'Opti Free', 'category' => InventoryItem::CATEGORY_SOLUTION, 'unit' => 'bottle', 'retail_price' => 490.00, 'cost_price' => 260.00, 'stock_quantity' => 2, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $alcon->id],
            ['sku' => 'SOL-ALL', 'name' => 'All', 'category' => InventoryItem::CATEGORY_SOLUTION, 'unit' => 'bottle', 'retail_price' => 320.00, 'cost_price' => 160.00, 'stock_quantity' => 7, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'SOL-NEWLOOK', 'name' => 'New look', 'category' => InventoryItem::CATEGORY_SOLUTION, 'unit' => 'bottle', 'retail_price' => 340.00, 'cost_price' => 175.00, 'stock_quantity' => 7, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'SOL-FASHIONLOOK', 'name' => 'Fashion Look', 'category' => InventoryItem::CATEGORY_SOLUTION, 'unit' => 'bottle', 'retail_price' => 350.00, 'cost_price' => 180.00, 'stock_quantity' => 4, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'SOL-LENSCARE', 'name' => 'Lens Care', 'category' => InventoryItem::CATEGORY_SOLUTION, 'unit' => 'bottle', 'retail_price' => 250.00, 'cost_price' => 110.00, 'stock_quantity' => 4, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'SOL-LENSCLEANER', 'name' => 'Lens Cleaner', 'category' => InventoryItem::CATEGORY_SOLUTION, 'unit' => 'bottle', 'retail_price' => 180.00, 'cost_price' => 75.00, 'stock_quantity' => 3, 'reorder_threshold' => 5, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'SOL-OPTIFOG', 'name' => 'Opti-fog', 'category' => InventoryItem::CATEGORY_SOLUTION, 'unit' => 'bottle', 'retail_price' => 390.00, 'cost_price' => 190.00, 'stock_quantity' => 5, 'reorder_threshold' => 4, 'tracks_batches' => true, 'supplier_id' => $opticalSupply->id],

            // Accessories & Protective Goggles
            ['sku' => 'ACC-CLIPON', 'name' => 'Clip-On', 'category' => InventoryItem::CATEGORY_ACCESSORY, 'unit' => 'pcs', 'retail_price' => 450.00, 'cost_price' => 180.00, 'stock_quantity' => 3, 'reorder_threshold' => 4, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'ACC-PADS', 'name' => 'Additional Pads', 'category' => InventoryItem::CATEGORY_ACCESSORY, 'unit' => 'pair', 'retail_price' => 80.00, 'cost_price' => 25.00, 'stock_quantity' => 6, 'reorder_threshold' => 5, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'ACC-TEMPLE-STOP', 'name' => 'Temple stopper', 'category' => InventoryItem::CATEGORY_ACCESSORY, 'unit' => 'pair', 'retail_price' => 90.00, 'cost_price' => 30.00, 'stock_quantity' => 8, 'reorder_threshold' => 5, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'ACC-CORD-ADULT', 'name' => 'Cord Adult', 'category' => InventoryItem::CATEGORY_ACCESSORY, 'unit' => 'pcs', 'retail_price' => 120.00, 'cost_price' => 45.00, 'stock_quantity' => 19, 'reorder_threshold' => 5, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'ACC-CORD-KIDS', 'name' => 'Cords Kids', 'category' => InventoryItem::CATEGORY_ACCESSORY, 'unit' => 'pcs', 'retail_price' => 110.00, 'cost_price' => 40.00, 'stock_quantity' => 9, 'reorder_threshold' => 5, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'GOG-WHITE', 'name' => 'White goggles', 'category' => InventoryItem::CATEGORY_GOGGLES, 'unit' => 'pcs', 'retail_price' => 350.00, 'cost_price' => 150.00, 'stock_quantity' => 0, 'reorder_threshold' => 3, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
            ['sku' => 'ACC-R-STOPPER', 'name' => 'R-stopper', 'category' => InventoryItem::CATEGORY_ACCESSORY, 'unit' => 'pair', 'retail_price' => 90.00, 'cost_price' => 30.00, 'stock_quantity' => 44, 'reorder_threshold' => 10, 'tracks_batches' => false, 'supplier_id' => $opticalSupply->id],
        ];

        foreach ($items as $itemData) {
            $item = InventoryItem::firstOrCreate(['sku' => $itemData['sku']], $itemData);

            if ($item->tracks_batches && $item->stock_quantity > 0 && $item->batches()->count() === 0) {
                InventoryBatch::create([
                    'inventory_item_id' => $item->id,
                    'lot_number' => 'LOT-' . str_replace('-', '', $item->sku) . '-A',
                    'expiration_date' => now()->addMonths(10)->toDateString(),
                    'quantity_received' => $item->stock_quantity,
                    'quantity_remaining' => $item->stock_quantity,
                    'cost_price' => $item->cost_price,
                    'received_at' => now(),
                ]);
            }
        }
    }
}
