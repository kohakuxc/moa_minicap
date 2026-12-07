<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinic_services')) {
            return;
        }

        DB::table('clinic_services')
            ->where('slug', 'prosthetic-artificial-eye')
            ->orWhere('name', 'Prosthetic/Artificial Eye')
            ->delete();

        Cache::forget('clinic_services.active');
    }

    public function down(): void
    {
        if (! Schema::hasTable('clinic_services')) {
            return;
        }

        $now = now();
        DB::table('clinic_services')->updateOrInsert(
            ['slug' => 'prosthetic-artificial-eye'],
            [
                'name' => 'Prosthetic/Artificial Eye',
                'category' => 'clinical',
                'duration_minutes' => 30,
                'fee' => 0.00,
                'description' => 'Consultation, custom fitting, professional polishing, and eye socket health checkups for ocular prosthetics (artificial eyes).',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        Cache::forget('clinic_services.active');
    }
};
