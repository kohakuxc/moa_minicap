<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoices')) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'cash_tendered')) {
                $table->decimal('cash_tendered', 10, 2)->nullable()->after('payment_method');
            }
            if (! Schema::hasColumn('invoices', 'cash_change')) {
                $table->decimal('cash_change', 10, 2)->nullable()->after('cash_tendered');
            }
            if (! Schema::hasColumn('invoices', 'gcash_reference_number')) {
                $table->string('gcash_reference_number', 100)->nullable()->index()->after('cash_change');
            }
            if (! Schema::hasColumn('invoices', 'gcash_sender_name')) {
                $table->string('gcash_sender_name', 150)->nullable()->after('gcash_reference_number');
            }
            if (! Schema::hasColumn('invoices', 'gcash_sender_number')) {
                $table->string('gcash_sender_number', 60)->nullable()->after('gcash_sender_name');
            }
            if (! Schema::hasColumn('invoices', 'gcash_amount')) {
                $table->decimal('gcash_amount', 10, 2)->nullable()->after('gcash_sender_number');
            }
            if (! Schema::hasColumn('invoices', 'gcash_paid_at')) {
                $table->string('gcash_paid_at', 100)->nullable()->after('gcash_amount');
            }
            if (! Schema::hasColumn('invoices', 'gcash_receipt_path')) {
                $table->string('gcash_receipt_path', 255)->nullable()->after('gcash_paid_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('invoices')) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                Schema::hasColumn('invoices', 'cash_tendered') ? 'cash_tendered' : null,
                Schema::hasColumn('invoices', 'cash_change') ? 'cash_change' : null,
                Schema::hasColumn('invoices', 'gcash_reference_number') ? 'gcash_reference_number' : null,
                Schema::hasColumn('invoices', 'gcash_sender_name') ? 'gcash_sender_name' : null,
                Schema::hasColumn('invoices', 'gcash_sender_number') ? 'gcash_sender_number' : null,
                Schema::hasColumn('invoices', 'gcash_amount') ? 'gcash_amount' : null,
                Schema::hasColumn('invoices', 'gcash_paid_at') ? 'gcash_paid_at' : null,
                Schema::hasColumn('invoices', 'gcash_receipt_path') ? 'gcash_receipt_path' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
