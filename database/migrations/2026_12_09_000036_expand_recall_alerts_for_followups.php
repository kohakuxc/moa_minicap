<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recall_alerts', function (Blueprint $table): void {
            if (! Schema::hasColumn('recall_alerts', 'source')) {
                $table->string('source', 40)->default('manual')->after('recall_type');
            }
            if (! Schema::hasColumn('recall_alerts', 'service_name')) {
                $table->string('service_name', 120)->nullable()->after('source');
            }
            if (! Schema::hasColumn('recall_alerts', 'interval_months')) {
                $table->unsignedSmallInteger('interval_months')->default(3)->after('service_name');
            }
            if (! Schema::hasColumn('recall_alerts', 'consultation_id')) {
                $table->foreignId('consultation_id')->nullable()->after('patient_id')->constrained('consultations')->nullOnDelete();
            }
            if (! Schema::hasColumn('recall_alerts', 'lab_order_id')) {
                $table->foreignId('lab_order_id')->nullable()->after('consultation_id')->constrained('lab_orders')->nullOnDelete();
            }
            if (! Schema::hasColumn('recall_alerts', 'appointment_id')) {
                $table->foreignId('appointment_id')->nullable()->after('lab_order_id')->constrained('appointments')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('recall_alerts', function (Blueprint $table): void {
            if (Schema::hasColumn('recall_alerts', 'appointment_id')) {
                $table->dropConstrainedForeignId('appointment_id');
            }
            if (Schema::hasColumn('recall_alerts', 'lab_order_id')) {
                $table->dropConstrainedForeignId('lab_order_id');
            }
            if (Schema::hasColumn('recall_alerts', 'consultation_id')) {
                $table->dropConstrainedForeignId('consultation_id');
            }
            foreach (['interval_months', 'service_name', 'source'] as $column) {
                if (Schema::hasColumn('recall_alerts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
