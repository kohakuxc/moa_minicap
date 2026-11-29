<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_registrations', function (Blueprint $table): void {
            if (! Schema::hasColumn('pending_registrations', 'email_otp_hash')) {
                $table->string('email_otp_hash')->nullable()->after('email_token_hash');
            }
            if (! Schema::hasColumn('pending_registrations', 'email_otp_expires_at')) {
                $table->timestamp('email_otp_expires_at')->nullable()->after('email_otp_hash');
            }
            if (! Schema::hasColumn('pending_registrations', 'email_otp_attempts')) {
                $table->unsignedSmallInteger('email_otp_attempts')->default(0)->after('email_otp_expires_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pending_registrations', function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['email_otp_hash', 'email_otp_expires_at', 'email_otp_attempts'],
                fn (string $column): bool => Schema::hasColumn('pending_registrations', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
