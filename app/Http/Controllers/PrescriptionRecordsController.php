<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PrescriptionRecordsController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $rxType = trim((string) $request->query('rx_type', ''));
        $eye = trim((string) $request->query('eye', ''));
        $doctorId = trim((string) $request->query('doctor_id', ''));

        $query = Prescription::with(['user', 'doctor'])
            ->latest('issued_at')
            ->latest('id');

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($builder) use ($pattern): void {
                $builder->whereRaw("LOWER(COALESCE(notes, '')) LIKE ?", [$pattern])
                    ->orWhereHas('user', function ($uq) use ($pattern): void {
                        $uq->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$pattern]);
                    })
                    ->orWhereHas('doctor', function ($dq) use ($pattern): void {
                        $dq->whereRaw('LOWER(name) LIKE ?', [$pattern]);
                    });
            });
        }

        if (in_array($rxType, ['spectacle', 'contact_lens'], true)) {
            $query->where('rx_type', $rxType);
        }

        if (in_array($eye, ['OD', 'OS'], true)) {
            $query->where('eye', $eye);
        }

        if ($doctorId !== '' && ctype_digit($doctorId)) {
            $query->where('doctor_id', (int) $doctorId);
        }

        $prescriptions = $query->paginate(15)->withQueryString();

        $prescribers = User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_OPTOMETRIST, User::ROLE_DOCTOR])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $today = now()->toDateString();
        $stats = [
            'total' => Prescription::count(),
            'active' => Prescription::where(function ($q) use ($today): void {
                $q->whereNull('expires_at')->orWhereDate('expires_at', '>=', $today);
            })->count(),
            'verified' => Prescription::where('is_verified', true)->count(),
        ];

        return view('admin.prescriptions', [
            'prescriptions' => $prescriptions,
            'prescribers' => $prescribers,
            'search' => $search,
            'rxType' => $rxType,
            'eye' => $eye,
            'doctorId' => $doctorId,
            'stats' => $stats,
        ]);
    }

    public function print(Request $request, Prescription $prescription)
    {
        Gate::authorize('view', $prescription);

        AuditLog::record($request->user(), 'prescription.viewed_or_printed', $prescription);

        $counterpart = Prescription::where('user_id', $prescription->user_id)
            ->where('id', '!=', $prescription->id)
            ->where('issued_at', $prescription->issued_at)
            ->first();

        $odPrescription = $prescription->eye === 'OD' ? $prescription : $counterpart;
        $osPrescription = $prescription->eye === 'OS' ? $prescription : $counterpart;

        return view('patient.prescriptions.print', [
            'user' => $request->user(),
            'patient' => $prescription->user,
            'prescription' => $prescription,
            'odPrescription' => $odPrescription,
            'osPrescription' => $osPrescription,
        ]);
    }
}
