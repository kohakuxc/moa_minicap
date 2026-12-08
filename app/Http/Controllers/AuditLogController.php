<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicService;
use App\Models\ClinicalExamination;
use App\Models\Consultation;
use App\Models\Frame;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\Prescription;
use App\Models\PurchaseOrder;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $filters = $this->extractFilters($request);

        $logs = $this->buildFilteredQuery($filters)
            ->paginate(25)
            ->withQueryString();

        $staffMembers = User::whereIn('role', [
            User::ROLE_ADMIN,
            User::ROLE_OPTOMETRIST,
            User::ROLE_DOCTOR,
            User::ROLE_RECEPTIONIST,
        ])->orderBy('name')->get(['id', 'name', 'role']);

        return view('admin.audit-logs', [
            'logs' => $logs,
            'staffMembers' => $staffMembers,
            'filters' => $filters,
            'totalCount' => AuditLog::count(),
            'todayCount' => AuditLog::whereDate('created_at', now()->toDateString())->count(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $filters = $this->extractFilters($request);
        $logs = $this->buildFilteredQuery($filters)->limit(5000)->get();

        AuditLog::record($request->user(), 'audit_logs.exported_csv', $request->user());

        $filename = 'audit-logs-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($logs): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Timestamp',
                'Actor Name',
                'Actor Role',
                'Action',
                'Target Type',
                'Target Context',
                'Subject ID',
            ]);

            foreach ($logs as $log) {
                fputcsv($handle, [
                    $this->sanitizeCsvCell($log->created_at?->format('Y-m-d H:i:s') ?? ''),
                    $this->sanitizeCsvCell($log->actor?->name ?? 'System / Automated Job'),
                    $this->sanitizeCsvCell($log->actor ? ucfirst($log->actor->role) : 'System'),
                    $this->sanitizeCsvCell((string) $log->action),
                    $this->sanitizeCsvCell(class_basename((string) $log->subject_type)),
                    $this->sanitizeCsvCell(self::describeSubject($log)),
                    $this->sanitizeCsvCell((string) $log->subject_id),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function extractFilters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'role' => trim((string) $request->query('role', '')),
            'actor_id' => trim((string) $request->query('actor_id', '')),
            'category' => trim((string) $request->query('category', '')),
            'from_date' => trim((string) $request->query('from_date', '')),
            'to_date' => trim((string) $request->query('to_date', '')),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     */
    protected function buildFilteredQuery(array $filters): Builder
    {
        $query = AuditLog::with(['actor', 'subject'])
            ->latest('created_at')
            ->latest('id');

        if ($filters['q'] !== '') {
            $pattern = '%' . mb_strtolower($filters['q']) . '%';
            $query->where(function (Builder $builder) use ($pattern): void {
                $builder->whereRaw('LOWER(action) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(subject_type) LIKE ?', [$pattern])
                    ->orWhereHas('actor', function (Builder $actorQuery) use ($pattern): void {
                        $actorQuery->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                    });
            });
        }

        if ($filters['role'] !== '') {
            if ($filters['role'] === 'system') {
                $query->whereNull('actor_id');
            } else {
                $role = $filters['role'];
                $query->whereHas('actor', fn (Builder $aq) => $aq->where('role', $role));
            }
        }

        if ($filters['actor_id'] !== '' && ctype_digit($filters['actor_id'])) {
            $query->where('actor_id', (int) $filters['actor_id']);
        }

        if ($filters['category'] !== '') {
            $prefixes = match ($filters['category']) {
                'appointments' => ['appointment.', 'doctor.availability', 'doctor.leave_block', 'clinic_service.'],
                'clinical' => ['prescription.', 'clinical_examination.', 'consultation.', 'patient_record.'],
                'billing' => ['invoice.', 'billing.'],
                'inventory' => ['frame.', 'inventory_item.', 'stock_movement.', 'purchase_order.', 'supplier.', 'lab_order.'],
                'queue' => ['queue_ticket.'],
                'staff' => ['staff.', 'admin.', 'auth.', 'user.'],
                default => [],
            };

            if ($prefixes !== []) {
                $query->where(function (Builder $builder) use ($prefixes): void {
                    foreach ($prefixes as $prefix) {
                        $builder->orWhere('action', 'like', $prefix . '%');
                    }
                });
            }
        }

        if ($filters['from_date'] !== '') {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if ($filters['to_date'] !== '') {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }

        return $query;
    }

    public static function describeSubject(AuditLog $log): string
    {
        $subject = $log->subject;
        $base = class_basename((string) $log->subject_type);

        if (! $subject) {
            return $base !== '' ? "{$base} #{$log->subject_id}" : 'Record #' . $log->subject_id;
        }

        return match (true) {
            $subject instanceof User => "{$subject->name} (" . ucfirst($subject->role) . ')',
            $subject instanceof Invoice => "{$subject->invoice_number} (₱" . number_format((float) $subject->patient_payable_amount, 2) . ')',
            $subject instanceof Frame => "{$subject->brand} {$subject->model_name} [{$subject->sku}]",
            $subject instanceof InventoryItem => "{$subject->name} [{$subject->sku}]",
            $subject instanceof Appointment => 'Appt #' . $subject->id . ' · ' . $subject->service,
            $subject instanceof Prescription => "Rx #{$subject->id} ({$subject->eye} · " . ucfirst((string) $subject->rx_type) . ')',
            $subject instanceof Consultation => $subject->record_number ? "{$subject->record_number} · {$subject->patient_name}" : "Consultation #{$subject->id}",
            $subject instanceof ClinicalExamination => "Exam #{$subject->id}",
            $subject instanceof LabOrder => "{$subject->order_number} ({$subject->lab_vendor})",
            $subject instanceof QueueTicket => "Ticket {$subject->ticket_number}",
            $subject instanceof PurchaseOrder => $subject->po_number ?? "PO #{$subject->id}",
            $subject instanceof ClinicService => $subject->name,
            default => "{$base} #{$log->subject_id}",
        };
    }

    protected function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
