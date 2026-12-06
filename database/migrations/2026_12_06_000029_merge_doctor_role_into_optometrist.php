<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            DB::table('users')
                ->where('role', 'doctor')
                ->update([
                    'role' => 'optometrist',
                    'updated_at' => now(),
                ]);
        }

        Cache::forget('doctors.active');
    }

    public function down(): void
    {
        // Intentional one-way role consolidation from doctor -> optometrist.
    }
};
