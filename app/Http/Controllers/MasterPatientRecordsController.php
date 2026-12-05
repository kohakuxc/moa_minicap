<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Consultation;
use App\Services\MasterPatientRecordService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterPatientRecordsController extends Controller
{
    public function __construct(
        protected MasterPatientRecordService $service
    ) {}

    public function index(Request $request)
    {
        $filters = $this->extractFilters($request);

        $consultations = $this->service
            ->buildQuery($filters)
            ->paginate(15)
            ->withQueryString();

        $columns = $this->service->columns();
        $columnGroups = $this->service->columnGroups();

        $rows = $consultations->getCollection()
            ->map(fn (Consultation $c): array => $this->service->mapConsultationRow($c));

        $stats = [
            'total_visits' => Consultation::count(),
            'completed_visits' => Consultation::where('status', Consultation::STATUS_COMPLETED)->count(),
            'intake_visits' => Consultation::where('status', Consultation::STATUS_INTAKE)->count(),
            'column_count' => count($columns),
        ];

        return view('admin.patient-records', [
            'consultations' => $consultations,
            'columns' => $columns,
            'columnGroups' => $columnGroups,
            'rows' => $rows,
            'filters' => $filters,
            'stats' => $stats,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->extractFilters($request);
        $columns = $this->service->columns();
        $headers = array_map(fn (array $col): string => $col['label'], $columns);

        $records = $this->service
            ->buildQuery($filters)
            ->limit(5000)
            ->get();

        AuditLog::record($request->user(), 'patient_records.exported_csv', $request->user());

        $filename = 'patient-records-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($headers, $records): void {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM so Microsoft Excel renders characters cleanly on open
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($records as $consultation) {
                $values = array_map(
                    fn (string $cell): string => $this->service->sanitizeCsvCell($cell),
                    $this->service->mapConsultationValues($consultation)
                );
                fputcsv($handle, $values);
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
            'status' => trim((string) $request->query('status', '')),
            'patient_type' => trim((string) $request->query('patient_type', '')),
            'from_date' => trim((string) $request->query('from_date', '')),
            'to_date' => trim((string) $request->query('to_date', '')),
        ];
    }
}
