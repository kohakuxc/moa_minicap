<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table): void {
            if (! Schema::hasColumn('consultations', 'clinical_examination_id')) {
                $table->foreignId('clinical_examination_id')
                    ->nullable()
                    ->after('queue_ticket_id')
                    ->constrained('clinical_examinations')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table): void {
            if (Schema::hasColumn('consultations', 'clinical_examination_id')) {
                $table->dropConstrainedForeignId('clinical_examination_id');
            }
        });
    }
};
