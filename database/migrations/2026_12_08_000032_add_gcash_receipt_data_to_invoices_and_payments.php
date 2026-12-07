<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'gcash_receipt_data')) {
                $table->longText('gcash_receipt_data')->nullable()->after('gcash_receipt_path');
            }
            if (! Schema::hasColumn('invoices', 'gcash_receipt_mime')) {
                $table->string('gcash_receipt_mime', 100)->nullable()->after('gcash_receipt_data');
            }
        });

        Schema::table('invoice_payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoice_payments', 'gcash_receipt_data')) {
                $table->longText('gcash_receipt_data')->nullable()->after('gcash_receipt_path');
            }
            if (! Schema::hasColumn('invoice_payments', 'gcash_receipt_mime')) {
                $table->string('gcash_receipt_mime', 100)->nullable()->after('gcash_receipt_data');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $cols = array_values(array_filter([
                Schema::hasColumn('invoices', 'gcash_receipt_data') ? 'gcash_receipt_data' : null,
                Schema::hasColumn('invoices', 'gcash_receipt_mime') ? 'gcash_receipt_mime' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('invoice_payments', function (Blueprint $table): void {
            $cols = array_values(array_filter([
                Schema::hasColumn('invoice_payments', 'gcash_receipt_data') ? 'gcash_receipt_data' : null,
                Schema::hasColumn('invoice_payments', 'gcash_receipt_mime') ? 'gcash_receipt_mime' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
