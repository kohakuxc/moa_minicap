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

        $descriptions = [
            'pediatric-strabismus-vision-therapy' => 'Eye checkups for children, evaluation of crossed or misaligned eyes (strabismus), eye teaming tests, and guided vision therapy exercises.',
            'myopia-control' => 'Specialized nearsightedness care for children and young adults to help slow down prescription increases through regular monitoring and tailored lens options.',
            'scleral-corneal-gp-contact-lenses' => 'Custom-fitted specialty hard (rigid gas-permeable) and scleral contact lenses designed for keratoconus, high astigmatism, and irregular corneas.',
            'low-vision' => 'Practical vision assessment and personalized recommendations for magnifiers, telescopes, and assistive tools to help make daily reading and tasks easier.',
            'prosthetic-artificial-eye' => 'Consultation, custom fitting, professional polishing, and eye socket health checkups for ocular prosthetics (artificial eyes).',
            'color-vision' => 'Detailed testing for color vision deficiency (color blindness), including screenings required for school, licensing, or employment.',
            'depth-perception' => 'Binocular 3D depth perception (stereopsis) testing for visual comfort, clinical evaluation, and workplace or licensing clearance.',
            'sports-vision' => 'Vision evaluation and training focused on tracking moving targets, hand-eye coordination, contrast sensitivity, and reaction speed for athletes.',
        ];

        $now = now();
        foreach ($descriptions as $slug => $description) {
            DB::table('clinic_services')
                ->where('slug', $slug)
                ->update([
                    'description' => $description,
                    'updated_at' => $now,
                ]);
        }

        Cache::forget('clinic_services.active');
    }

    public function down(): void
    {
        if (! Schema::hasTable('clinic_services')) {
            return;
        }

        $previous = [
            'pediatric-strabismus-vision-therapy' => 'Pediatric eye evaluation, strabismus assessment, binocular coordination testing, and customized vision therapy.',
            'myopia-control' => 'Evidence-based myopia progression management and monitoring for children and young adults.',
            'scleral-corneal-gp-contact-lenses' => 'Specialty rigid gas-permeable (GP) and scleral lens fitting for keratoconus, high astigmatism, and irregular corneas.',
            'low-vision' => 'Functional vision assessment and optical/non-optical assistive device prescription for visual impairment.',
            'prosthetic-artificial-eye' => 'Ocular prosthetic consultation, fitting, polishing, and socket health evaluation.',
            'color-vision' => 'Comprehensive color vision deficiency testing and occupational screening.',
            'depth-perception' => 'Stereopsis and binocular depth perception evaluation for clinical and occupational clearance.',
            'sports-vision' => 'Dynamic visual acuity, hand-eye coordination, contrast sensitivity, and performance vision training.',
        ];

        $now = now();
        foreach ($previous as $slug => $description) {
            DB::table('clinic_services')
                ->where('slug', $slug)
                ->update([
                    'description' => $description,
                    'updated_at' => $now,
                ]);
        }

        Cache::forget('clinic_services.active');
    }
};
