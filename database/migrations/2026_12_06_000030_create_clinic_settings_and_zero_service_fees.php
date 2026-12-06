<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('clinic_settings')->insert([
            'key' => 'consultation_fee',
            'value' => '1500.00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (Schema::hasTable('clinic_services')) {
            DB::table('clinic_services')->update([
                'fee' => 0.00,
                'updated_at' => $now,
            ]);
        }

        Cache::forget('clinic_services.active');
        Cache::forget('clinic_settings.consultation_fee');
    }

    public function down(): void
    {
        if (Schema::hasTable('clinic_services')) {
            DB::table('clinic_services')->update([
                'fee' => 1500.00,
                'updated_at' => now(),
            ]);
        }

        Schema::dropIfExists('clinic_settings');
        Cache::forget('clinic_services.active');
        Cache::forget('clinic_settings.consultation_fee');
    }
};
