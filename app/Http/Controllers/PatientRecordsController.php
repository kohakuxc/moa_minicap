<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class PatientRecordsController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $today = now()->toDateString();

        $query = User::where('role', User::ROLE_PATIENT)
            ->withCount([
                'appointments',
                'prescriptions as active_prescriptions_count' => function ($q) use ($today): void {
                    $q->where(function ($sub) use ($today): void {
                        $sub->whereNull('expires_at')
                            ->orWhereDate('expires_at', '>=', $today);
                    });
                },
            ])
            ->withMax('appointments as last_visit_at', 'starts_at')
            ->latest('created_at');

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $digits = preg_replace('/\D+/', '', $search);
            $digitsPattern = $digits !== '' ? '%' . $digits . '%' : null;

            $query->where(function ($builder) use ($pattern, $digitsPattern): void {
                $builder->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$pattern])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);

                if ($digitsPattern !== null) {
                    $builder->orWhereRaw("COALESCE(phone, '') LIKE ?", [$digitsPattern]);
                }
            });
        }

        $patients = $query->paginate(15)->withQueryString();

        $stats = [
            'total_patients' => User::where('role', User::ROLE_PATIENT)->count(),
            'with_phone' => User::where('role', User::ROLE_PATIENT)->whereNotNull('phone')->where('phone', '!=', '')->count(),
        ];

        return view('admin.patients.index', [
            'patients' => $patients,
            'search' => $search,
            'stats' => $stats,
        ]);
    }

    public function show(Request $request, User $user)
    {
        abort_unless($user->isPatient(), 404);

        AuditLog::record($request->user(), 'patient_record.viewed', $user);

        $activeTab = (string) $request->query('tab', 'appointments');
        if (! in_array($activeTab, ['appointments', 'clinical', 'prescriptions', 'invoices'], true)) {
            $activeTab = 'appointments';
        }

        $appointments = $user->appointments()
            ->with(['doctor', 'clinicService', 'digitalIntake'])
            ->latest('starts_at')
            ->get();

        $consultations = $user->consultations()
            ->with(['optometrist', 'createdBy'])
            ->latest('consultation_date')
            ->latest('id')
            ->get();

        $examinations = $user->clinicalExaminations()
            ->with('optometrist')
            ->latest('created_at')
            ->latest('id')
            ->get();

        $prescriptions = $user->prescriptions()
            ->with('doctor')
            ->latest('issued_at')
            ->get();

        $invoices = $user->invoices()
            ->with(['items', 'creator', 'labOrder'])
            ->latest('created_at')
            ->get();

        return view('admin.patients.show', [
            'patient' => $user,
            'activeTab' => $activeTab,
            'appointments' => $appointments,
            'consultations' => $consultations,
            'examinations' => $examinations,
            'prescriptions' => $prescriptions,
            'invoices' => $invoices,
        ]);
    }
}
