<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices') && ! Schema::hasColumn('invoices', 'balance_due')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->decimal('balance_due', 10, 2)->default(0.00)->after('total_paid');
            });

            DB::table('invoices')->whereIn('payment_status', ['unpaid', 'partially_paid'])->update([
                'balance_due' => DB::raw('CASE WHEN patient_payable_amount - total_paid > 0 THEN patient_payable_amount - total_paid ELSE 0 END'),
            ]);
        }

        if (Schema::hasTable('lab_orders')) {
            Schema::table('lab_orders', function (Blueprint $table): void {
                if (! Schema::hasColumn('lab_orders', 'supplier_id')) {
                    $table->foreignId('supplier_id')->nullable()->after('optician_id')->constrained('suppliers')->nullOnDelete();
                }
                if (! Schema::hasColumn('lab_orders', 'supplier_email')) {
                    $table->string('supplier_email')->nullable()->after('lab_vendor');
                }
                if (! Schema::hasColumn('lab_orders', 'supplier_notified_at')) {
                    $table->timestamp('supplier_notified_at')->nullable()->after('supplier_email');
                }
            });
        }

        if (! Schema::hasTable('invoice_payments')) {
            Schema::create('invoice_payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->string('installment_type', 40)->default('full'); // full, down_payment, balance_settlement
                $table->decimal('amount', 10, 2);
                $table->string('payment_method', 30)->default('cash'); // cash, gcash
                $table->decimal('cash_tendered', 10, 2)->nullable();
                $table->decimal('cash_change', 10, 2)->nullable();
                $table->string('gcash_reference_number', 100)->nullable();
                $table->string('gcash_sender_name', 150)->nullable();
                $table->string('gcash_sender_number', 60)->nullable();
                $table->decimal('gcash_amount', 10, 2)->nullable();
                $table->string('gcash_paid_at', 100)->nullable();
                $table->string('gcash_receipt_path')->nullable();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('paid_at')->useCurrent();
                $table->timestamps();

                $table->index(['invoice_id', 'paid_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');

        if (Schema::hasTable('lab_orders')) {
            Schema::table('lab_orders', function (Blueprint $table): void {
                if (Schema::hasColumn('lab_orders', 'supplier_notified_at')) {
                    $table->dropColumn('supplier_notified_at');
                }
                if (Schema::hasColumn('lab_orders', 'supplier_email')) {
                    $table->dropColumn('supplier_email');
                }
                if (Schema::hasColumn('lab_orders', 'supplier_id')) {
                    $table->dropConstrainedForeignId('supplier_id');
                }
            });
        }

        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'balance_due')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->dropColumn('balance_due');
            });
        }
    }
};
