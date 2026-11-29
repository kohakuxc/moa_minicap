<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Discard HMO tables and columns
        Schema::dropIfExists('hmo_claims');

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table): void {
                if (Schema::hasColumn('invoices', 'hmo_provider_id')) {
                    $table->dropConstrainedForeignId('hmo_provider_id');
                }
                if (Schema::hasColumn('invoices', 'hmo_covered_amount')) {
                    $table->dropColumn('hmo_covered_amount');
                }
            });
        }

        Schema::dropIfExists('hmo_providers');

        if (Schema::hasTable('digital_intakes')) {
            Schema::table('digital_intakes', function (Blueprint $table): void {
                $columnsToDrop = array_values(array_filter([
                    Schema::hasColumn('digital_intakes', 'hmo_provider_name') ? 'hmo_provider_name' : null,
                    Schema::hasColumn('digital_intakes', 'hmo_member_id') ? 'hmo_member_id' : null,
                ]));
                if ($columnsToDrop !== []) {
                    $table->dropColumn($columnsToDrop);
                }
            });
        }

        // 2. Merge any existing optician accounts into receptionist
        if (Schema::hasTable('users')) {
            DB::table('users')
                ->where('role', 'optician')
                ->update(['role' => 'receptionist']);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('hmo_providers')) {
            Schema::create('hmo_providers', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('code', 50)->unique();
                $table->string('contact_email', 120)->nullable();
                $table->string('contact_phone', 50)->nullable();
                $table->text('coverage_terms')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table): void {
                if (! Schema::hasColumn('invoices', 'hmo_provider_id')) {
                    $table->foreignId('hmo_provider_id')->nullable()->constrained('hmo_providers')->nullOnDelete();
                }
                if (! Schema::hasColumn('invoices', 'hmo_covered_amount')) {
                    $table->decimal('hmo_covered_amount', 10, 2)->default(0.00);
                }
            });
        }

        if (! Schema::hasTable('hmo_claims')) {
            Schema::create('hmo_claims', function (Blueprint $table): void {
                $table->id();
                $table->string('claim_number', 40)->unique();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->foreignId('hmo_provider_id')->constrained('hmo_providers')->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
                $table->string('member_id', 100);
                $table->string('approval_code', 100)->nullable();
                $table->decimal('claimed_amount', 10, 2)->default(0.00);
                $table->decimal('approved_amount', 10, 2)->default(0.00);
                $table->string('status', 30)->default('pending')->index();
                $table->text('rejection_reason')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->timestamps();

                $table->index(['hmo_provider_id', 'status']);
            });
        }

        if (Schema::hasTable('digital_intakes')) {
            Schema::table('digital_intakes', function (Blueprint $table): void {
                if (! Schema::hasColumn('digital_intakes', 'hmo_provider_name')) {
                    $table->string('hmo_provider_name', 120)->nullable();
                }
                if (! Schema::hasColumn('digital_intakes', 'hmo_member_id')) {
                    $table->string('hmo_member_id', 100)->nullable();
                }
            });
        }
    }
};
