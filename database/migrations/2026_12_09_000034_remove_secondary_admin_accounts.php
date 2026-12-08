<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        // Clean up the legacy seeded secondary demo admin (admin@moa.test) while keeping the primary Admin.
        DB::table('users')
            ->where('role', User::ROLE_ADMIN)
            ->whereRaw("LOWER(TRIM(email)) = 'admin@moa.test'")
            ->update(['role' => User::ROLE_PATIENT]);
    }

    public function down(): void
    {
        // Intentional cleanup of legacy seeded admin@moa.test account.
    }
};
