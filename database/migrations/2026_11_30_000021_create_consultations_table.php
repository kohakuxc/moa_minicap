<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultations', function (Blueprint $table): void {
            $table->id();
            $table->string('record_number', 40)->unique();
            $table->date('consultation_date');
            $table->string('patient_type', 10)->default('new'); // old | new

            $table->foreignId('patient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('queue_ticket_id')->nullable()->constrained('queue_tickets')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('optometrist_id')->nullable()->constrained('users')->nullOnDelete();

            // Patient Demographics & Contact Info (Form Header)
            $table->string('patient_name', 150);
            $table->string('address', 255)->nullable();
            $table->date('birthday')->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('contact_no', 40)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->string('civil_status', 40)->nullable();
            $table->string('facebook', 150)->nullable();

            // Visit Reason & Clinical History
            $table->text('reason_for_visit')->nullable();
            $table->text('chief_complaint')->nullable();
            $table->text('associated_complaint')->nullable();
            $table->text('ocular_history')->nullable();
            $table->text('medication')->nullable();
            $table->text('medical_history')->nullable();

            // AR Reading (Auto-Refractometer)
            $table->decimal('ar_od_sph', 5, 2)->nullable();
            $table->decimal('ar_od_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('ar_od_axis')->nullable();
            $table->string('ar_od_notes', 120)->nullable();
            $table->decimal('ar_os_sph', 5, 2)->nullable();
            $table->decimal('ar_os_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('ar_os_axis')->nullable();
            $table->string('ar_os_notes', 120)->nullable();

            // VA W/O Correction
            $table->string('va_uncorrected_ph', 40)->nullable();
            $table->string('va_uncorrected_od', 40)->nullable();
            $table->string('va_uncorrected_os', 40)->nullable();

            // Habitual Rx
            $table->decimal('habitual_od_sph', 5, 2)->nullable();
            $table->decimal('habitual_od_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('habitual_od_axis')->nullable();
            $table->decimal('habitual_od_add', 4, 2)->nullable();
            $table->string('habitual_od_va', 40)->nullable();
            $table->decimal('habitual_od_pd', 5, 2)->nullable();

            $table->decimal('habitual_os_sph', 5, 2)->nullable();
            $table->decimal('habitual_os_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('habitual_os_axis')->nullable();
            $table->decimal('habitual_os_add', 4, 2)->nullable();
            $table->string('habitual_os_va', 40)->nullable();
            $table->decimal('habitual_os_pd', 5, 2)->nullable();

            // Manifest Refraction
            $table->decimal('manifest_od_sph', 5, 2)->nullable();
            $table->decimal('manifest_od_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('manifest_od_axis')->nullable();
            $table->decimal('manifest_od_add', 4, 2)->nullable();
            $table->string('manifest_od_va', 40)->nullable();
            $table->decimal('manifest_od_pd', 5, 2)->nullable();

            $table->decimal('manifest_os_sph', 5, 2)->nullable();
            $table->decimal('manifest_os_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('manifest_os_axis')->nullable();
            $table->decimal('manifest_os_add', 4, 2)->nullable();
            $table->string('manifest_os_va', 40)->nullable();
            $table->decimal('manifest_os_pd', 5, 2)->nullable();
            $table->decimal('manifest_add', 4, 2)->nullable();

            // Remarks & Workflow Status
            $table->text('remarks')->nullable();
            $table->string('status', 30)->default('intake'); // intake | completed
            $table->timestamps();

            $table->index(['consultation_date', 'created_at']);
            $table->index(['patient_id', 'consultation_date']);
            $table->index('patient_name');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultations');
    }
};
