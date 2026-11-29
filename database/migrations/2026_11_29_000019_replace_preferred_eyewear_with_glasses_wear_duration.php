<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('digital_intakes')) {
            Schema::table('digital_intakes', function (Blueprint $table): void {
                if (Schema::hasColumn('digital_intakes', 'preferred_eyewear') && ! Schema::hasColumn('digital_intakes', 'glasses_wear_duration')) {
                    $table->renameColumn('preferred_eyewear', 'glasses_wear_duration');
                } elseif (! Schema::hasColumn('digital_intakes', 'glasses_wear_duration')) {
                    $table->string('glasses_wear_duration', 60)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('digital_intakes')) {
            Schema::table('digital_intakes', function (Blueprint $table): void {
                if (Schema::hasColumn('digital_intakes', 'glasses_wear_duration') && ! Schema::hasColumn('digital_intakes', 'preferred_eyewear')) {
                    $table->renameColumn('glasses_wear_duration', 'preferred_eyewear');
                }
            });
        }
    }
};
