<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\ClinicalExamination;
use App\Models\Consultation;
use App\Models\Invoice;
use App\Models\QueueTicket;
use App\Models\RecallAlert;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MasterPatientRecordService
{
    /**
     * Canonical 24-column specification for the read-only Patient Records master sheet.
     *
     * @return list<array{key: string, label: string, group: string}>
     */
    public function columns(): array
    {
        return [
            ['key' => 'patient_name', 'label' => 'Patient Name', 'group' => 'Identity & Contact'],
            ['key' => 'contact_no', 'label' => 'Contact No.', 'group' => 'Identity & Contact'],
            ['key' => 'patient_type', 'label' => 'Patient Type', 'group' => 'Identity & Contact'],

            ['key' => 'service_info', 'label' => 'Service & Related Info', 'group' => 'Service & Consultation'],
            ['key' => 'consultation_occurred_at', 'label' => 'Consultation Occurred', 'group' => 'Service & Consultation'],
            ['key' => 'consultation_duration', 'label' => 'Consultation Duration', 'group' => 'Service & Consultation'],

            ['key' => 'invoice_no', 'label' => 'Invoice No.', 'group' => 'Billing & Payment'],
            ['key' => 'invoice_items', 'label' => 'Invoice Items', 'group' => 'Billing & Payment'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'group' => 'Billing & Payment'],
            ['key' => 'discount', 'label' => 'Discount', 'group' => 'Billing & Payment'],
            ['key' => 'payable_amount', 'label' => 'Payable Amount', 'group' => 'Billing & Payment'],
            ['key' => 'total_paid', 'label' => 'Total Paid', 'group' => 'Billing & Payment'],
            ['key' => 'payment_method', 'label' => 'Payment Method', 'group' => 'Billing & Payment'],
            ['key' => 'cash_tendered', 'label' => 'Cash Tendered', 'group' => 'Billing & Payment'],
            ['key' => 'cash_change', 'label' => 'Cash Change', 'group' => 'Billing & Payment'],
            ['key' => 'gcash_ref_no', 'label' => 'GCash Ref No.', 'group' => 'Billing & Payment'],
            ['key' => 'gcash_sender_name', 'label' => 'GCash Sender Name', 'group' => 'Billing & Payment'],
            ['key' => 'gcash_sender_no', 'label' => 'GCash Sender No.', 'group' => 'Billing & Payment'],
            ['key' => 'payment_status', 'label' => 'Payment Status', 'group' => 'Billing & Payment'],
            ['key' => 'refund_reason', 'label' => 'Refund Reason', 'group' => 'Billing & Payment'],

            ['key' => 'recall_type', 'label' => 'Recall Type', 'group' => 'Recall Alerts'],
            ['key' => 'recall_due_date', 'label' => 'Recall Due Date', 'group' => 'Recall Alerts'],
            ['key' => 'recall_status', 'label' => 'Recall Status', 'group' => 'Recall Alerts'],
            ['key' => 'recall_notes', 'label' => 'Recall Notes', 'group' => 'Recall Alerts'],
        ];
    }

    /**
     * Group header spans for rendering the multi-tier table header.
     *
     * @return list<array{group: string, span: int}>
     */
    public function columnGroups(): array
    {
        $groups = [];
        foreach ($this->columns() as $col) {
            $lastIndex = count($groups) - 1;
            if ($lastIndex >= 0 && $groups[$lastIndex]['group'] === $col['group']) {
                $groups[$lastIndex]['span']++;
            } else {
                $groups[] = ['group' => $col['group'], 'span' => 1];
            }
        }

        return $groups;
    }

    /**
     * Build the filtered query for master consultation rows with eager loading.
     *
     * @param  array<string, string>  $filters
     */
    public function buildQuery(array $filters): Builder
    {
        $query = Consultation::query()
            ->with([
                'patient.recallAlerts',
                'patient.invoices.items',
                'patient.invoices.labOrder.prescription',
                'optometrist',
                'queueTicket.clinicService',
                'appointment.clinicService',
                'appointment.queueTicket.clinicService',
                'appointment.invoices.items',
                'appointment.clinicalExamination.optometrist',
                'clinicalExamination.optometrist',
            ])
            ->latest('consultation_date')
            ->latest('id');

        $search = $filters['q'] ?? '';
        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function (Builder $builder) use ($pattern): void {
                $builder->whereRaw('LOWER(patient_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(record_number) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(contact_no, '')) LIKE ?", [$pattern])
                    ->orWhereHas('patient', function (Builder $pq) use ($pattern): void {
                        $pq->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$pattern])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                    });
            });
        }

        $status = $filters['status'] ?? '';
        if (in_array($status, [Consultation::STATUS_INTAKE, Consultation::STATUS_COMPLETED], true)) {
            $query->where('status', $status);
        }

        $patientType = $filters['patient_type'] ?? '';
        if (in_array($patientType, [Consultation::PATIENT_TYPE_OLD, Consultation::PATIENT_TYPE_NEW], true)) {
            $query->where('patient_type', $patientType);
        }

        $fromDate = $filters['from_date'] ?? '';
        if ($fromDate !== '') {
            $query->whereDate('consultation_date', '>=', $fromDate);
        }

        $toDate = $filters['to_date'] ?? '';
        if ($toDate !== '') {
            $query->whereDate('consultation_date', '<=', $toDate);
        }

        return $query;
    }

    /**
     * Map a single Consultation visit into the 24-column associative array keyed by column key.
     *
     * @return array<string, string>
     */
    public function mapConsultationRow(Consultation $c): array
    {
        $patient = $c->patient;
        $appt = $c->appointment;
        $ticket = $c->queueTicket ?? $appt?->queueTicket;
        $exam = $c->clinicalExamination ?? $appt?->clinicalExamination;

        $invoices = $this->resolveInvoices($c, $appt, $exam?->id);
        $recall = $this->resolveRecall($c);

        return [
            'patient_name' => $this->val($c->patient_name ?: $patient?->name),
            'contact_no' => $this->val($c->contact_no ?: $patient?->phone),
            'patient_type' => $c->patient_type ? ucfirst($c->patient_type) : '',

            'service_info' => $this->resolveServiceInfo($c, $appt, $ticket, $exam),
            'consultation_occurred_at' => $this->resolveConsultationOccurredAt($c, $appt, $ticket),
            'consultation_duration' => $this->resolveConsultationDuration($c, $appt, $ticket, $exam),

            'invoice_no' => $invoices->pluck('invoice_number')->filter()->implode('; '),
            'invoice_items' => $invoices->flatMap(fn (Invoice $inv) => $inv->items)
                ->map(fn ($item) => "{$item->description} (x{$item->quantity}: PHP " . number_format((float) $item->line_total, 2) . ')')
                ->implode(' | '),
            'subtotal' => $invoices->isNotEmpty() ? number_format((float) $invoices->sum('subtotal'), 2, '.', '') : '',
            'discount' => $invoices->isNotEmpty() ? number_format((float) $invoices->sum('discount_amount'), 2, '.', '') : '',
            'payable_amount' => $invoices->isNotEmpty() ? number_format((float) $invoices->sum('patient_payable_amount'), 2, '.', '') : '',
            'total_paid' => $invoices->isNotEmpty() ? number_format((float) $invoices->sum('total_paid'), 2, '.', '') : '',
            'payment_method' => $invoices->map(fn (Invoice $inv) => $inv->paymentMethodLabel())->unique()->implode('; '),
            'cash_tendered' => $this->sumNullable($invoices, 'cash_tendered'),
            'cash_change' => $this->sumNullable($invoices, 'cash_change'),
            'gcash_ref_no' => $invoices->pluck('gcash_reference_number')->filter()->implode('; '),
            'gcash_sender_name' => $invoices->pluck('gcash_sender_name')->filter()->implode('; '),
            'gcash_sender_no' => $invoices->pluck('gcash_sender_number')->filter()->implode('; '),
            'payment_status' => $invoices->pluck('payment_status')->filter()->map(fn ($s) => ucfirst(str_replace('_', ' ', $s)))->unique()->implode('; '),
            'refund_reason' => $invoices->pluck('refund_reason')->filter()->implode('; '),

            'recall_type' => $recall?->recall_type ? ucfirst(str_replace('_', ' ', $recall->recall_type)) : '',
            'recall_due_date' => $recall?->due_date?->format('Y-m-d') ?? '',
            'recall_status' => $recall?->status ? ucfirst($recall->status) : '',
            'recall_notes' => $this->val($recall?->notes),
        ];
    }

    /**
     * Convert a mapped row into an ordered list of values matching `columns()`.
     *
     * @return list<string>
     */
    public function mapConsultationValues(Consultation $c): array
    {
        $row = $this->mapConsultationRow($c);

        return array_map(
            fn (array $col): string => $row[$col['key']] ?? '',
            $this->columns()
        );
    }

    public function sanitizeCsvCell(string $value): string
    {
        if (
            $value !== ''
            && ! preg_match('/^[+-]?\d+(?:\.\d+)?$/', $value)
            && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
        ) {
            return "'" . $value;
        }

        return $value;
    }

    protected function resolveServiceInfo(
        Consultation $c,
        ?Appointment $appt,
        ?QueueTicket $ticket,
        ?ClinicalExamination $exam
    ): string {
        $clinicService = $appt?->clinicService ?? $ticket?->clinicService;
        $serviceName = $this->val($appt?->service ?? $clinicService?->name ?? $c->reason_for_visit);

        $parts = [];
        if ($serviceName !== '') {
            $parts[] = $serviceName;
        }

        if ($clinicService) {
            if (filled($clinicService->category)) {
                $parts[] = 'Category: ' . ucfirst(str_replace('_', ' ', $clinicService->category));
            }
            if ($clinicService->fee !== null) {
                $parts[] = 'Fee: PHP ' . number_format((float) $clinicService->fee, 2);
            }
        }

        $scheduledMinutes = $appt?->duration_minutes ?? $clinicService?->duration_minutes;
        if ($scheduledMinutes !== null) {
            $parts[] = "Scheduled: {$scheduledMinutes} min";
        }

        $doctorName = $this->val($c->optometrist?->name ?? $exam?->optometrist?->name ?? $appt?->specialist);
        if ($doctorName !== '') {
            $parts[] = "Doctor: {$doctorName}";
        }

        $reason = $this->val($c->reason_for_visit);
        if ($reason !== '' && mb_strtolower($reason) !== mb_strtolower($serviceName)) {
            $parts[] = "Reason: {$reason}";
        }

        $notes = $this->val($appt?->notes);
        if ($notes !== '') {
            $parts[] = "Notes: {$notes}";
        }

        if ($clinicService && filled($clinicService->description)) {
            $parts[] = trim((string) $clinicService->description);
        }

        return implode(' | ', $parts);
    }

    protected function resolveConsultationOccurredAt(
        Consultation $c,
        ?Appointment $appt,
        ?QueueTicket $ticket
    ): string {
        $startedAt = $ticket?->called_at
            ?? $appt?->starts_at
            ?? $c->created_at;

        if ($startedAt) {
            return $startedAt->format('Y-m-d H:i:s');
        }

        return $c->consultation_date?->format('Y-m-d') ?? '';
    }

    protected function resolveConsultationDuration(
        Consultation $c,
        ?Appointment $appt,
        ?QueueTicket $ticket,
        ?ClinicalExamination $exam
    ): string {
        $startAt = $ticket?->called_at ?? $c->created_at ?? $appt?->starts_at;
        $endAt = $ticket?->completed_at
            ?? $exam?->signed_at
            ?? ($c->status === Consultation::STATUS_COMPLETED ? $c->updated_at : null);

        if ($startAt instanceof CarbonInterface && $endAt instanceof CarbonInterface && $endAt->greaterThanOrEqualTo($startAt)) {
            $minutes = (int) $startAt->diffInMinutes($endAt);
            if ($minutes > 0) {
                return $this->formatMinutes($minutes);
            }

            if ($c->status === Consultation::STATUS_COMPLETED) {
                $scheduledMinutes = $appt?->duration_minutes ?? $appt?->clinicService?->duration_minutes ?? $ticket?->clinicService?->duration_minutes;

                return $scheduledMinutes !== null
                    ? "< 1 min (Scheduled: {$scheduledMinutes} min)"
                    : '< 1 min';
            }
        }

        $scheduledMinutes = $appt?->duration_minutes ?? $appt?->clinicService?->duration_minutes ?? $ticket?->clinicService?->duration_minutes;
        if ($scheduledMinutes !== null) {
            return "{$scheduledMinutes} min (Scheduled)";
        }

        return '';
    }

    protected function formatMinutes(int $totalMinutes): string
    {
        if ($totalMinutes < 60) {
            return "{$totalMinutes} min";
        }

        $hours = intdiv($totalMinutes, 60);
        $mins = $totalMinutes % 60;

        return $mins > 0 ? "{$hours} hr {$mins} min" : "{$hours} hr";
    }

    /**
     * @return Collection<int, Invoice>
     */
    protected function resolveInvoices(Consultation $c, ?Appointment $appt, ?int $examId): Collection
    {
        $matched = collect();

        if ($appt && $appt->invoices->isNotEmpty()) {
            $matched = $matched->merge($appt->invoices);
        }

        $patient = $c->patient;
        if ($patient && $patient->invoices->isNotEmpty()) {
            $dateStr = $c->consultation_date?->toDateString();
            $extra = $patient->invoices->filter(function (Invoice $inv) use ($examId, $dateStr): bool {
                if ($examId && $inv->labOrder?->prescription?->examination_id === $examId) {
                    return true;
                }

                return $inv->appointment_id === null
                    && $dateStr !== null
                    && $inv->created_at?->toDateString() === $dateStr;
            });
            $matched = $matched->merge($extra);
        }

        return $matched->unique('id')->values();
    }

    protected function resolveRecall(Consultation $c): ?RecallAlert
    {
        $recalls = $c->patient?->recallAlerts;
        if (! $recalls || $recalls->isEmpty()) {
            return null;
        }

        return $recalls->sortByDesc('due_date')->sortByDesc('id')->first();
    }

    protected function val(mixed $value): string
    {
        return $value === null ? '' : trim((string) $value);
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     */
    protected function sumNullable(Collection $invoices, string $field): string
    {
        $values = $invoices->pluck($field)->filter(fn ($v): bool => $v !== null);
        if ($values->isEmpty()) {
            return '';
        }

        return number_format((float) $values->sum(), 2, '.', '');
    }
}
