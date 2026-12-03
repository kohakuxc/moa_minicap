<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('clinic_services')) {
            $newServices = [
                [
                    'name' => 'Pediatric, Strabismus & Vision Therapy',
                    'slug' => 'pediatric-strabismus-vision-therapy',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Pediatric eye evaluation, strabismus assessment, binocular coordination testing, and customized vision therapy.',
                    'is_active' => true,
                ],
                [
                    'name' => 'Myopia Control',
                    'slug' => 'myopia-control',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Evidence-based myopia progression management and monitoring for children and young adults.',
                    'is_active' => true,
                ],
                [
                    'name' => 'Scleral & Corneal GP Contact Lenses',
                    'slug' => 'scleral-corneal-gp-contact-lenses',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Specialty rigid gas-permeable (GP) and scleral lens fitting for keratoconus, high astigmatism, and irregular corneas.',
                    'is_active' => true,
                ],
                [
                    'name' => 'Low Vision',
                    'slug' => 'low-vision',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Functional vision assessment and optical/non-optical assistive device prescription for visual impairment.',
                    'is_active' => true,
                ],
                [
                    'name' => 'Prosthetic/Artificial Eye',
                    'slug' => 'prosthetic-artificial-eye',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Ocular prosthetic consultation, fitting, polishing, and socket health evaluation.',
                    'is_active' => true,
                ],
                [
                    'name' => 'Color Vision',
                    'slug' => 'color-vision',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Comprehensive color vision deficiency testing and occupational screening.',
                    'is_active' => true,
                ],
                [
                    'name' => 'Depth Perception',
                    'slug' => 'depth-perception',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Stereopsis and binocular depth perception evaluation for clinical and occupational clearance.',
                    'is_active' => true,
                ],
                [
                    'name' => 'Sports Vision',
                    'slug' => 'sports-vision',
                    'category' => 'clinical',
                    'duration_minutes' => 30,
                    'fee' => 1500.00,
                    'description' => 'Dynamic visual acuity, hand-eye coordination, contrast sensitivity, and performance vision training.',
                    'is_active' => true,
                ],
            ];

            $newSlugs = array_column($newServices, 'slug');
            DB::table('clinic_services')->whereNotIn('slug', $newSlugs)->delete();

            foreach ($newServices as $service) {
                $exists = DB::table('clinic_services')->where('slug', $service['slug'])->exists();
                if ($exists) {
                    DB::table('clinic_services')->where('slug', $service['slug'])->update(array_merge($service, [
                        'updated_at' => $now,
                    ]));
                } else {
                    DB::table('clinic_services')->insert(array_merge($service, [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                }
            }
        }

        if (Schema::hasTable('users') && DB::table('users')->count() > 0) {
            // Ensure Dr. MOA exists as the single active doctor (doctor role)
            $drMoa = DB::table('users')
                ->where('email', 'doctor@moa.test')
                ->first();

            if ($drMoa) {
                DB::table('users')->where('id', $drMoa->id)->update([
                    'name' => 'Dr. MOA',
                    'role' => 'doctor',
                    'updated_at' => $now,
                ]);
                $drMoaId = $drMoa->id;
            } else {
                $drMoaId = DB::table('users')->insertGetId([
                    'name' => 'Dr. MOA',
                    'email' => 'doctor@moa.test',
                    'canonical_email' => 'doctor@moa.test',
                    'role' => 'doctor',
                    'password' => Hash::make('password'),
                    'email_verified_at' => $now,
                    'profile_completed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Reassign any references from extra seeded doctors (optometrist@moa.test) to Dr. MOA, then remove them
            $extraDoctors = DB::table('users')
                ->whereIn('email', ['optometrist@moa.test'])
                ->where('id', '!=', $drMoaId)
                ->pluck('id');

            if ($extraDoctors->isNotEmpty()) {
                if (Schema::hasTable('appointments')) {
                    DB::table('appointments')->whereIn('doctor_id', $extraDoctors)->update(['doctor_id' => $drMoaId]);
                }
                if (Schema::hasTable('prescriptions')) {
                    DB::table('prescriptions')->whereIn('doctor_id', $extraDoctors)->update(['doctor_id' => $drMoaId]);
                }
                if (Schema::hasTable('clinical_examinations')) {
                    DB::table('clinical_examinations')->whereIn('optometrist_id', $extraDoctors)->update(['optometrist_id' => $drMoaId]);
                }
                if (Schema::hasTable('consultations')) {
                    DB::table('consultations')->whereIn('optometrist_id', $extraDoctors)->update(['optometrist_id' => $drMoaId]);
                    DB::table('consultations')->whereIn('created_by', $extraDoctors)->update(['created_by' => $drMoaId]);
                    DB::table('consultations')->whereIn('updated_by', $extraDoctors)->update(['updated_by' => $drMoaId]);
                }
                if (Schema::hasTable('doctor_availabilities')) {
                    DB::table('doctor_availabilities')->whereIn('doctor_id', $extraDoctors)->update(['doctor_id' => $drMoaId]);
                }
                if (Schema::hasTable('doctor_leave_blocks')) {
                    DB::table('doctor_leave_blocks')->whereIn('doctor_id', $extraDoctors)->update(['doctor_id' => $drMoaId]);
                }
                if (Schema::hasTable('audit_logs')) {
                    DB::table('audit_logs')->whereIn('actor_id', $extraDoctors)->update(['actor_id' => $drMoaId]);
                }

                DB::table('users')->whereIn('id', $extraDoctors)->delete();
            }
        }

        Cache::forget('doctors.active');
        Cache::forget('clinic_services.active');
    }

    public function down(): void
    {
        // Data reset migration is intentionally non-destructive on rollback.
    }
};
