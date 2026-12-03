<?php

namespace Database\Seeders;

use App\Models\ClinicService;
use App\Models\DoctorAvailability;
use App\Models\Frame;
use App\Models\LensCatalog;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Core Staff and Patients
        $admin = User::updateOrCreate(['email' => 'admin@moa.test'], [
            'name' => 'Clinic Administrator',
            'role' => User::ROLE_ADMIN,
            'phone' => '555-0199',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $receptionist = User::updateOrCreate(['email' => 'receptionist@moa.test'], [
            'name' => 'Sarah Jenkins (Front Desk & Dispensing)',
            'role' => User::ROLE_RECEPTIONIST,
            'phone' => '555-0196',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        // Single active clinic doctor (Dr. MOA)
        $doctor = User::updateOrCreate(['email' => 'doctor@moa.test'], [
            'name' => 'Dr. MOA',
            'role' => User::ROLE_DOCTOR,
            'phone' => '555-0100',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $patient = User::updateOrCreate(['email' => 'patient@moa.test'], [
            'name' => 'Jane Cooper',
            'role' => User::ROLE_PATIENT,
            'phone' => '555-0101',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        // Doctor Availability
        $nextWeekday = now()->addWeek()->nextWeekday()->setTime(9, 0);
        DoctorAvailability::firstOrCreate([
            'doctor_id' => $doctor->id,
            'starts_at' => $nextWeekday,
        ], [
            'ends_at' => $nextWeekday->copy()->addHours(8),
        ]);

        // 2. Specialized Clinic Services (Fixed at ₱1,500.00)
        $services = [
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

        $keepSlugs = array_column($services, 'slug');
        ClinicService::whereNotIn('slug', $keepSlugs)->delete();

        foreach ($services as $serviceData) {
            ClinicService::updateOrCreate(['slug' => $serviceData['slug']], $serviceData);
        }

        // 3. Optical Inventory: Frames
        $frames = [
            [
                'sku' => 'MOA-AT-001',
                'brand' => 'Aether Titanium',
                'model_name' => 'Komorebi Minimalist',
                'category' => 'spectacle',
                'shape' => 'round',
                'material' => 'titanium',
                'color' => 'Matte Bronze',
                'gender' => 'unisex',
                'eye_size' => 49,
                'bridge_size' => 20,
                'temple_length' => 142,
                'retail_price' => 4850.00,
                'cost_price' => 2200.00,
                'stock_quantity' => 12,
                'reorder_threshold' => 4,
                'supplier_name' => 'Kyoto Optical Craft',
                'image_url' => '/asset/img/reading.png',
            ],
            [
                'sku' => 'MOA-AT-002',
                'brand' => 'Aether Titanium',
                'model_name' => 'Aero Square',
                'category' => 'spectacle',
                'shape' => 'rectangular',
                'material' => 'titanium',
                'color' => 'Brushed Gunmetal',
                'gender' => 'mens',
                'eye_size' => 54,
                'bridge_size' => 17,
                'temple_length' => 145,
                'retail_price' => 5200.00,
                'cost_price' => 2400.00,
                'stock_quantity' => 8,
                'reorder_threshold' => 3,
                'supplier_name' => 'Kyoto Optical Craft',
                'image_url' => '/asset/img/prescription.png',
            ],
            [
                'sku' => 'MOA-AC-101',
                'brand' => 'Mazzuchelli Artisan',
                'model_name' => 'Amber Tortoise Heritage',
                'category' => 'spectacle',
                'shape' => 'cat-eye',
                'material' => 'acetate',
                'color' => 'Amber Havana',
                'gender' => 'womens',
                'eye_size' => 51,
                'bridge_size' => 18,
                'temple_length' => 140,
                'retail_price' => 3950.00,
                'cost_price' => 1800.00,
                'stock_quantity' => 15,
                'reorder_threshold' => 5,
                'supplier_name' => 'Venezia Eyewear SpA',
                'image_url' => '/asset/img/sunglasses.png',
            ],
            [
                'sku' => 'MOA-SG-201',
                'brand' => 'Solaris Polarized',
                'model_name' => 'Aviator Titanium Gold',
                'category' => 'sunglasses',
                'shape' => 'aviator',
                'material' => 'titanium',
                'color' => 'Champagne Gold / Green G-15',
                'gender' => 'unisex',
                'eye_size' => 58,
                'bridge_size' => 14,
                'temple_length' => 140,
                'retail_price' => 6400.00,
                'cost_price' => 2900.00,
                'stock_quantity' => 6,
                'reorder_threshold' => 3,
                'supplier_name' => 'Solaris Global',
                'image_url' => '/asset/img/sunglasses.png',
            ],
            [
                'sku' => 'MOA-AC-105',
                'brand' => 'Nordic Ultem',
                'model_name' => 'Featherweight Urban',
                'category' => 'spectacle',
                'shape' => 'geometric',
                'material' => 'ultem',
                'color' => 'Translucent Smoke',
                'gender' => 'unisex',
                'eye_size' => 50,
                'bridge_size' => 19,
                'temple_length' => 142,
                'retail_price' => 2800.00,
                'cost_price' => 1100.00,
                'stock_quantity' => 3, // Low stock for alerts
                'reorder_threshold' => 5,
                'supplier_name' => 'ScandiVision Supplies',
                'image_url' => '/asset/img/reading.png',
            ],
        ];

        foreach ($frames as $frameData) {
            Frame::updateOrCreate(['sku' => $frameData['sku']], $frameData);
        }

        // 5. Standard Optical Lens Catalog
        $lenses = [
            [
                'name' => 'Standard Single Vision 1.56 UV400 HMC',
                'index' => '1.56',
                'type' => 'single_vision',
                'coating' => 'Hard Multi-Coated Anti-Reflective',
                'price' => 1200.00,
            ],
            [
                'name' => 'High-Index 1.60 Blue-Shield Digital Filter',
                'index' => '1.60',
                'type' => 'single_vision',
                'coating' => 'Blue-Light Absorbing + Hydrophobic AR',
                'price' => 2400.00,
            ],
            [
                'name' => 'Ultra-Thin 1.67 Aspheric Photochromic Transitions',
                'index' => '1.67',
                'type' => 'single_vision',
                'coating' => 'Rapid Light-Adaptive UV420',
                'price' => 4500.00,
            ],
            [
                'name' => 'Digital Freeform Progressive 1.60 Wide-Corridor',
                'index' => '1.60',
                'type' => 'progressive',
                'coating' => 'Premium Anti-Scratch + Glare-Reduction',
                'price' => 6800.00,
            ],
        ];

        foreach ($lenses as $lensData) {
            LensCatalog::updateOrCreate(['name' => $lensData['name']], $lensData);
        }

        $this->call(InventorySeeder::class);
    }
}
