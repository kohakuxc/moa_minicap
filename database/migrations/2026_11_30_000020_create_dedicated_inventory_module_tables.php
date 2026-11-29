<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 40)->nullable()->unique();
            $table->string('contact_person', 120)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('payment_terms', 80)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->default(7);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['name', 'is_active']);
        });

        Schema::table('frames', function (Blueprint $table): void {
            if (! Schema::hasColumn('frames', 'supplier_id')) {
                $table->foreignId('supplier_id')->nullable()->after('supplier_name')->constrained('suppliers')->nullOnDelete();
            }
            if (! Schema::hasColumn('frames', 'barcode')) {
                $table->string('barcode', 80)->nullable()->after('sku')->index();
            }
            if (! Schema::hasColumn('frames', 'reserved_quantity')) {
                $table->integer('reserved_quantity')->default(0)->after('stock_quantity');
            }
            if (! Schema::hasColumn('frames', 'price_tier_label')) {
                $table->string('price_tier_label', 60)->nullable()->after('retail_price')->index();
            }
            if (! Schema::hasColumn('frames', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 60)->unique();
            $table->string('barcode', 80)->nullable()->index();
            $table->string('name', 140);
            $table->string('brand', 100)->nullable();
            $table->string('category', 50)->default('accessory')->index(); // contact_lens, eye_drops, solution, accessory, goggles, other
            $table->string('unit', 30)->default('pcs'); // pcs, box, bottle, pack, pair
            $table->decimal('retail_price', 10, 2)->default(0.00);
            $table->decimal('cost_price', 10, 2)->nullable();
            $table->integer('stock_quantity')->default(0);
            $table->integer('reserved_quantity')->default(0);
            $table->integer('reorder_threshold')->default(5);
            $table->boolean('tracks_batches')->default(false);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('supplier_name', 120)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index(['category', 'is_active']);
            $table->index(['name', 'is_active']);
        });

        Schema::create('inventory_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('lot_number', 80);
            $table->date('expiration_date')->nullable()->index();
            $table->integer('quantity_received')->default(0);
            $table->integer('quantity_remaining')->default(0);
            $table->decimal('cost_price', 10, 2)->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['inventory_item_id', 'lot_number']);
            $table->index(['inventory_item_id', 'expiration_date', 'quantity_remaining'], 'inv_batches_fefo_idx');
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->string('stockable_type', 120);
            $table->unsignedBigInteger('stockable_id');
            $table->foreignId('batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->string('movement_type', 40)->index(); // opening, receive, sale, return, adjustment, damage, expired_writeoff, count_variance, reservation_hold, reservation_release
            $table->integer('quantity_delta');
            $table->integer('balance_after');
            $table->string('reason_code', 50)->nullable();
            $table->text('notes')->nullable();
            $table->string('reference_type', 120)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at')->useCurrent()->index();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['stockable_type', 'stockable_id', 'occurred_at'], 'stock_movements_item_date_idx');
            $table->index(['reference_type', 'reference_id'], 'stock_movements_ref_idx');
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('po_number', 40)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('status', 30)->default('draft')->index(); // draft, ordered, partially_received, received, cancelled
            $table->date('expected_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->string('stockable_type', 120);
            $table->unsignedBigInteger('stockable_id');
            $table->integer('quantity_ordered');
            $table->integer('quantity_received')->default(0);
            $table->decimal('unit_cost', 10, 2)->default(0.00);
            $table->string('lot_number', 80)->nullable();
            $table->date('expiration_date')->nullable();
            $table->timestamps();

            $table->index(['stockable_type', 'stockable_id'], 'po_items_stockable_idx');
        });

        // Database-level non-negative stock safeguards on PostgreSQL
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE frames ADD CONSTRAINT frames_stock_non_negative CHECK (stock_quantity >= 0 AND reserved_quantity >= 0)');
            DB::statement('ALTER TABLE inventory_items ADD CONSTRAINT inventory_items_stock_non_negative CHECK (stock_quantity >= 0 AND reserved_quantity >= 0)');
            DB::statement('ALTER TABLE inventory_batches ADD CONSTRAINT inventory_batches_qty_non_negative CHECK (quantity_received >= 0 AND quantity_remaining >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE frames DROP CONSTRAINT IF EXISTS frames_stock_non_negative');
            DB::statement('ALTER TABLE inventory_items DROP CONSTRAINT IF EXISTS inventory_items_stock_non_negative');
            DB::statement('ALTER TABLE inventory_batches DROP CONSTRAINT IF EXISTS inventory_batches_qty_non_negative');
        }

        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('inventory_batches');
        Schema::dropIfExists('inventory_items');

        Schema::table('frames', function (Blueprint $table): void {
            if (Schema::hasColumn('frames', 'supplier_id')) {
                $table->dropConstrainedForeignId('supplier_id');
            }
            $columns = array_values(array_filter([
                Schema::hasColumn('frames', 'barcode') ? 'barcode' : null,
                Schema::hasColumn('frames', 'reserved_quantity') ? 'reserved_quantity' : null,
                Schema::hasColumn('frames', 'price_tier_label') ? 'price_tier_label' : null,
                Schema::hasColumn('frames', 'deleted_at') ? 'deleted_at' : null,
            ]));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::dropIfExists('suppliers');
    }
};
