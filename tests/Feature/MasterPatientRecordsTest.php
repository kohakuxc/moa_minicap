<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ClinicService;
use App\Models\ClinicalExamination;
use App\Models\Consultation;
use App\Models\Frame;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LabOrder;
use App\Models\LensCatalog;
use App\Models\Prescription;
use App\Models\QueueTicket;
use App\Models\RecallAlert;
use App\Models\User;
use App\Services\MasterPatientRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterPatientRecordsTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(string $role, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ], $overrides));
    }

    public function test_rbac_and_strictly_read_only_routes(): void
    {
        $patient = $this->verifiedUser(User::ROLE_PATIENT);
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST);
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST);
        $admin = $this->verifiedUser(User::ROLE_ADMIN);

        $this->get('/admin/patient-records')->assertRedirect('/login');
        $this->actingAs($patient)->get('/admin/patient-records')->assertForbidden();
        $this->actingAs($patient)->get('/admin/patient-records/export')->assertForbidden();

        foreach ([$receptionist, $optometrist, $admin] as $staff) {
            $response = $this->actingAs($staff)->get('/admin/patient-records');
            $response->assertOk();
            $response->assertSee('View-Only Master Records');
            $response->assertSee('Export CSV (Excel)');
            $response->assertSee('Patient Records');
        }

        // Strictly read-only: no mutation routes exist on /admin/patient-records
        $this->actingAs($admin)->post('/admin/patient-records', [])->assertStatus(405);
        $this->actingAs($admin)->patch('/admin/patient-records', [])->assertStatus(405);
        $this->actingAs($admin)->delete('/admin/patient-records')->assertStatus(405);
    }

    public function test_master_patient_records_displays_24_columns_and_exports_csv(): void
    {
        $service = app(MasterPatientRecordService::class);
        $columns = $service->columns();
        $this->assertCount(24, $columns);
        $this->assertSame('Patient Name', $columns[0]['label']);
        $this->assertSame('Contact No.', $columns[1]['label']);
        $this->assertSame('Patient Type', $columns[2]['label']);
        $this->assertSame('Service & Related Info', $columns[3]['label']);
        $this->assertSame('Consultation Occurred', $columns[4]['label']);
        $this->assertSame('Consultation Duration', $columns[5]['label']);

        $groups = collect($service->columnGroups())->pluck('group')->all();
        $this->assertSame(['Identity & Contact', 'Service & Consultation', 'Billing & Payment', 'Recall Alerts'], $groups);

        $admin = $this->verifiedUser(User::ROLE_ADMIN, ['name' => 'Clinic Admin']);
        $optometrist = $this->verifiedUser(User::ROLE_OPTOMETRIST, ['name' => 'Dr. Moa Optometrist']);
        $receptionist = $this->verifiedUser(User::ROLE_RECEPTIONIST, ['name' => 'Front Desk Staff']);
        $patient = $this->verifiedUser(User::ROLE_PATIENT, [
            'name' => 'Maria Clara Santos',
            'email' => 'maria@example.com',
            'phone' => '+639171112233',
            'date_of_birth' => '1994-03-15',
        ]);

        $clinicService = ClinicService::create([
            'name' => 'Comprehensive Eye Exam',
            'slug' => 'comprehensive-eye-exam',
            'category' => 'clinical',
            'duration_minutes' => 30,
            'fee' => 800.00,
            'is_active' => true,
        ]);

        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $optometrist->id,
            'service_id' => $clinicService->id,
            'service' => $clinicService->name,
            'specialist' => $optometrist->name,
            'starts_at' => '2026-12-05 13:00:00',
            'duration_minutes' => 30,
            'status' => 'completed',
        ]);

        $ticket = QueueTicket::create([
            'ticket_number' => 'A-010',
            'appointment_id' => $appointment->id,
            'patient_id' => $patient->id,
            'patient_name' => $patient->name,
            'service_id' => $clinicService->id,
            'status' => QueueTicket::STATUS_COMPLETED,
            'check_in_time' => '2026-12-05 12:50:00',
            'called_at' => '2026-12-05 13:02:00',
            'completed_at' => '2026-12-05 13:35:00',
        ]);

        $exam = ClinicalExamination::create([
            'patient_id' => $patient->id,
            'optometrist_id' => $optometrist->id,
            'appointment_id' => $appointment->id,
            'diagnosis' => 'Compound myopic astigmatism',
            'signed_at' => '2026-12-05 13:35:00',
        ]);

        $rxOd = Prescription::create([
            'user_id' => $patient->id,
            'examination_id' => $exam->id,
            'doctor_id' => $optometrist->id,
            'eye' => 'OD',
            'rx_type' => 'spectacle',
            'sphere' => -1.75,
            'issued_at' => '2026-12-05',
            'expires_at' => '2028-12-05',
        ]);

        Consultation::create([
            'record_number' => 'CF-2026-0001',
            'consultation_date' => '2026-12-05',
            'patient_type' => Consultation::PATIENT_TYPE_NEW,
            'patient_id' => $patient->id,
            'appointment_id' => $appointment->id,
            'queue_ticket_id' => $ticket->id,
            'clinical_examination_id' => $exam->id,
            'created_by' => $receptionist->id,
            'updated_by' => $optometrist->id,
            'optometrist_id' => $optometrist->id,
            'patient_name' => $patient->name,
            'address' => '123 Katipunan Ave, QC',
            'birthday' => '1994-03-15',
            'age' => 32,
            'contact_no' => '+639171112233',
            'occupation' => 'Architect',
            'civil_status' => 'Single',
            'facebook' => 'fb.com/mariaclara',
            'status' => Consultation::STATUS_COMPLETED,
        ]);

        $frame = Frame::create([
            'sku' => 'MOA-TI-101',
            'brand' => 'Komorebi',
            'model_name' => 'Kanso',
            'retail_price' => 3500.00,
            'stock_quantity' => 5,
        ]);

        $lens = LensCatalog::create([
            'name' => '1.67 High-Index',
            'index' => '1.67',
            'type' => 'single_vision',
            'coating' => 'anti-reflective',
            'price' => 1500.00,
        ]);

        $labOrder = LabOrder::create([
            'order_number' => 'LAB-20261205-0001',
            'patient_id' => $patient->id,
            'prescription_id' => $rxOd->id,
            'frame_id' => $frame->id,
            'lens_catalog_id' => $lens->id,
            'optician_id' => $receptionist->id,
            'lab_vendor' => 'In-House Edging',
            'status' => LabOrder::STATUS_ORDERED,
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-20261205-ABC12',
            'patient_id' => $patient->id,
            'appointment_id' => $appointment->id,
            'lab_order_id' => $labOrder->id,
            'subtotal' => 4300.00,
            'discount_amount' => 0.00,
            'patient_payable_amount' => 4300.00,
            'total_paid' => 4300.00,
            'payment_method' => Invoice::METHOD_CASH,
            'cash_tendered' => 5000.00,
            'cash_change' => 700.00,
            'payment_status' => Invoice::STATUS_PAID,
            'created_by' => $receptionist->id,
        ]);

        InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'item_type' => 'frame',
            'item_id' => $frame->id,
            'description' => 'Frame: Komorebi Kanso',
            'quantity' => 1,
            'unit_price' => 3500.00,
            'line_total' => 3500.00,
        ]);

        RecallAlert::create([
            'patient_id' => $patient->id,
            'recall_type' => RecallAlert::TYPE_ANNUAL_EXAM,
            'due_date' => '2027-12-05',
            'status' => RecallAlert::STATUS_PENDING,
            'notes' => '12-month routine vision check',
        ]);

        $view = $this->actingAs($admin)->get('/admin/patient-records?q=Maria');
        $view->assertOk();
        $view->assertSee('Maria Clara Santos');
        $view->assertSee('+639171112233');
        $view->assertSee('Comprehensive Eye Exam');
        $view->assertSee('2026-12-05 13:02:00');
        $view->assertSee('33 min');
        $view->assertSee('INV-20261205-ABC12');
        $view->assertSee('12-month routine vision check');
        // Removed identity/clinical/lab groups and columns must not appear in the records table
        $html = $view->getContent();
        $tableStart = strpos($html, '<table class="pr-matrix-table">');
        $this->assertNotFalse($tableStart);
        $tableEnd = strpos($html, '</table>', $tableStart);
        $this->assertNotFalse($tableEnd);
        $recordsTableHtml = substr($html, $tableStart, $tableEnd - $tableStart);

        $view->assertDontSee('123 Katipunan Ave, QC');
        $view->assertDontSee('Architect');
        $view->assertDontSee('fb.com/mariaclara');
        $view->assertDontSee('Consultation Meta');
        $view->assertDontSee('AR Reading');
        $view->assertDontSee('Habitual Rx');
        $view->assertDontSee('Manifest Refraction');
        // Scoped to the records table because the shared sidebar includes "EHR Clinical Exams".
        $this->assertStringNotContainsString('EHR Clinical Exam', $recordsTableHtml);
        $view->assertDontSee('Prescriptions (OD & OS)');
        $view->assertDontSee('Try-On & Lab Order');
        $view->assertDontSee('LAB-20261205-0001');

        // Export CSV and verify exact 24 columns & UTF-8 BOM
        $export = $this->actingAs($admin)->get('/admin/patient-records/export?status=completed');
        $export->assertOk();
        $csvContent = $export->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);

        $cleanCsv = substr($csvContent, 3);
        $lines = array_values(array_filter(explode("\n", str_replace("\r\n", "\n", trim($cleanCsv)))));
        $this->assertCount(2, $lines);

        $headerRow = str_getcsv($lines[0]);
        $dataRow = str_getcsv($lines[1]);

        $this->assertCount(24, $headerRow);
        $this->assertCount(24, $dataRow);
        $this->assertSame('Patient Name', $headerRow[0]);
        $this->assertSame('Maria Clara Santos', $dataRow[0]);

        $mapped = array_combine($headerRow, $dataRow);
        $this->assertSame('+639171112233', $mapped['Contact No.']);
        $this->assertSame('New', $mapped['Patient Type']);
        $this->assertStringContainsString('Comprehensive Eye Exam', $mapped['Service & Related Info']);
        $this->assertStringContainsString('Category: Clinical', $mapped['Service & Related Info']);
        $this->assertStringContainsString('Fee: PHP 800.00', $mapped['Service & Related Info']);
        $this->assertStringContainsString('Doctor: Dr. Moa Optometrist', $mapped['Service & Related Info']);
        $this->assertSame('2026-12-05 13:02:00', $mapped['Consultation Occurred']);
        $this->assertSame('33 min', $mapped['Consultation Duration']);
        $this->assertSame('INV-20261205-ABC12', $mapped['Invoice No.']);
        $this->assertSame('4300.00', $mapped['Payable Amount']);
        $this->assertSame('Annual exam', $mapped['Recall Type']);
        $this->assertArrayNotHasKey('Patient ID', $mapped);
        $this->assertArrayNotHasKey('Birthday', $mapped);
        $this->assertArrayNotHasKey('Age', $mapped);
        $this->assertArrayNotHasKey('Civil Status', $mapped);
        $this->assertArrayNotHasKey('Occupation', $mapped);
        $this->assertArrayNotHasKey('Address', $mapped);
        $this->assertArrayNotHasKey('Email', $mapped);
        $this->assertArrayNotHasKey('Facebook', $mapped);
        $this->assertArrayNotHasKey('Consultation Record No.', $mapped);
        $this->assertArrayNotHasKey('Manifest OD SPH', $mapped);
        $this->assertArrayNotHasKey('Lab Order No.', $mapped);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'patient_records.exported_csv',
        ]);
    }
}
