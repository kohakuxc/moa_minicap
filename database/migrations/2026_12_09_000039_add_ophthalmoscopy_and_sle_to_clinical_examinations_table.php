<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinical_examinations')) {
            return;
        }

        Schema::table('clinical_examinations', function (Blueprint $table): void {
            if (! Schema::hasColumn('clinical_examinations', 'internal_exam')) {
                $table->json('internal_exam')->nullable()->after('fundus_notes');
            }
            if (! Schema::hasColumn('clinical_examinations', 'external_exam')) {
                $table->json('external_exam')->nullable()->after('internal_exam');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('clinical_examinations')) {
            return;
        }

        Schema::table('clinical_examinations', function (Blueprint $table): void {
            foreach (['external_exam', 'internal_exam'] as $col) {
                if (Schema::hasColumn('clinical_examinations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
