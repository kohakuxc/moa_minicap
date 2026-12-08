<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StaffManagementController extends Controller
{
    /**
     * Display the list of staff and administrator accounts.
     */
    public function index(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Administrator privileges are required to manage clinic staff accounts.');

        $staffRoles = [
            User::ROLE_ADMIN,
            User::ROLE_DOCTOR,
            User::ROLE_OPTOMETRIST,
            User::ROLE_RECEPTIONIST,
        ];

        $staffMembers = User::active()
            ->whereIn('role', $staffRoles)
            ->orderByRaw("
                CASE 
                    WHEN LOWER(TRIM(email)) = ? THEN 1
                    WHEN role = 'admin' THEN 2
                    WHEN role = 'doctor' THEN 3
                    WHEN role = 'optometrist' THEN 4
                    WHEN role = 'receptionist' THEN 5
                    ELSE 6
                END
            ", [User::ORIGINAL_ADMIN_EMAIL])
            ->orderBy('name')
            ->get();

        $archivedStaff = User::archived()
            ->whereIn('role', $staffRoles)
            ->orderByDesc('archived_at')
            ->orderBy('name')
            ->get();

        $stats = [
            'total_staff' => $staffMembers->count(),
            'total_admins' => $staffMembers->where('role', User::ROLE_ADMIN)->count(),
            'total_clinical' => $staffMembers->whereIn('role', [User::ROLE_DOCTOR, User::ROLE_OPTOMETRIST])->count(),
            'total_reception' => $staffMembers->where('role', User::ROLE_RECEPTIONIST)->count(),
        ];

        return view('admin.staff', [
            'staffMembers' => $staffMembers,
            'archivedStaff' => $archivedStaff,
            'stats' => $stats,
            'currentUser' => $request->user(),
        ]);
    }

    /**
     * Register a new administrator or staff member.
     */
    public function store(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Administrator privileges required.');

        $allowedRoles = $request->user()->isOriginalAdmin()
            ? [User::ROLE_ADMIN, User::ROLE_OPTOMETRIST, User::ROLE_RECEPTIONIST]
            : [User::ROLE_OPTOMETRIST, User::ROLE_RECEPTIONIST];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in($allowedRoles)],
            'password' => ['required', 'string', 'min:8'],
        ], [
            'role.in' => $request->user()->isOriginalAdmin()
                ? 'Please select a valid clinic staff role.'
                : 'Only the original Admin account can create another Admin.',
        ]);

        $newUser = User::create([
            'name' => Str::squish($validated['name']),
            'email' => Str::lower(trim($validated['email'])),
            'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            'role' => $validated['role'],
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        AuditLog::record($request->user(), 'staff.created:'.$newUser->role, $newUser);
        Cache::forget('doctors.active');

        return back()->with('success', "New account for \"{$newUser->name}\" created with role \"".ucfirst($newUser->role)."\".");
    }

    /**
     * Update an existing administrator or staff member's information.
     */
    public function update(Request $request, User $user)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Administrator privileges required.');

        // Invariant: The original admin (doctor.demo@moa.local) cannot be demoted or have their email changed
        if ($user->isOriginalAdmin()) {
            if ($request->input('role') !== User::ROLE_ADMIN) {
                return back()->withErrors(['role' => 'The original administrator account (doctor.demo@moa.local) cannot be demoted from the Admin role.']);
            }
            if (Str::lower(trim($request->input('email'))) !== User::ORIGINAL_ADMIN_EMAIL) {
                return back()->withErrors(['email' => 'The email address for the original administrator (doctor.demo@moa.local) is permanent and cannot be modified.']);
            }
        }

        // Prevent sole remaining admin from demoting themselves
        if ($request->user()->id === $user->id && $request->input('role') !== User::ROLE_ADMIN) {
            $otherAdmins = User::where('role', User::ROLE_ADMIN)->where('id', '!=', $user->id)->count();
            if ($otherAdmins === 0) {
                return back()->withErrors(['role' => 'You cannot remove your own administrator status while you are the only active admin.']);
            }
        }

        if ($user->isAdmin() && ! $user->isOriginalAdmin() && $user->id !== $request->user()->id && ! $request->user()->isOriginalAdmin()) {
            abort(403, 'Only the original Admin account can modify another administrator.');
        }

        $allowedRoles = $user->isOriginalAdmin()
            ? [User::ROLE_ADMIN]
            : ($request->user()->isOriginalAdmin() || $user->id === $request->user()->id
                ? [User::ROLE_ADMIN, User::ROLE_OPTOMETRIST, User::ROLE_RECEPTIONIST]
                : [User::ROLE_OPTOMETRIST, User::ROLE_RECEPTIONIST]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in($allowedRoles)],
            'password' => ['nullable', 'string', 'min:8'],
        ], [
            'role.in' => 'Only the original Admin account can assign the Admin role.',
        ]);

        $user->name = Str::squish($validated['name']);
        if (! $user->isOriginalAdmin()) {
            $user->email = Str::lower(trim($validated['email']));
            $user->role = $validated['role'];
        }
        $user->phone = ! empty($validated['phone']) ? trim($validated['phone']) : null;

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        AuditLog::record($request->user(), 'staff.updated', $user);
        Cache::forget('doctors.active');

        return back()->with('success', "Information for \"{$user->name}\" updated successfully.");
    }

    /**
     * Archive a staff account and disable all clinic & login access.
     */
    public function archive(Request $request, User $user)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Administrator privileges required.');

        if ($user->isOriginalAdmin()) {
            return back()->withErrors(['error' => 'The original administrator account (doctor.demo@moa.local) cannot be archived or deactivated.']);
        }

        if ($request->user()->id === $user->id) {
            return back()->withErrors(['error' => 'You cannot archive your own administrator account.']);
        }

        if ($user->isAdmin() && ! $request->user()->isOriginalAdmin()) {
            return back()->withErrors(['error' => 'Only the original Admin account can archive another administrator.']);
        }

        if (! User::hasArchivedAtColumn()) {
            return back()->withErrors(['error' => 'Database migration for account archiving has not been applied yet.']);
        }

        $user->update(['archived_at' => now()]);

        AuditLog::record($request->user(), 'staff.archived', $user);
        Cache::forget('doctors.active');

        return back()->with('success', "Account archived for \"{$user->name}\". Login and clinic access have been disabled.");
    }

    /**
     * Restore a previously archived staff account.
     */
    public function restore(Request $request, User $user)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Administrator privileges required.');

        if ($user->isAdmin() && ! $request->user()->isOriginalAdmin()) {
            return back()->withErrors(['error' => 'Only the original Admin account can restore another administrator.']);
        }

        if (! User::hasArchivedAtColumn()) {
            return back()->withErrors(['error' => 'Database migration for account archiving has not been applied yet.']);
        }

        $user->update(['archived_at' => null]);

        AuditLog::record($request->user(), 'staff.restored', $user);
        Cache::forget('doctors.active');

        return back()->with('success', "Archived account restored for \"{$user->name}\".");
    }

    /**
     * Backward-compatible alias for archiving a staff account.
     */
    public function revoke(Request $request, User $user)
    {
        return $this->archive($request, $user);
    }

    /**
     * Display the current administrator's self-profile edit form.
     */
    public function profile(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Administrator privileges required.');

        return view('admin.profile', [
            'adminUser' => $request->user(),
        ]);
    }

    /**
     * Update the logged-in administrator's own profile and password.
     */
    public function updateProfile(Request $request)
    {
        $admin = $request->user();
        abort_unless($admin->isAdmin(), 403, 'Administrator privileges required.');

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ];

        if (! $admin->isOriginalAdmin()) {
            $rules['email'] = ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($admin->id)];
        }

        if ($request->filled('new_password')) {
            $rules['current_password'] = ['required', 'current_password'];
            $rules['new_password'] = ['required', 'string', 'min:8', 'confirmed'];
        }

        $validated = $request->validate($rules);

        $admin->name = Str::squish($validated['name']);
        $admin->phone = $validated['phone'] ? trim($validated['phone']) : null;

        if (! $admin->isOriginalAdmin() && isset($validated['email'])) {
            $admin->email = Str::lower(trim($validated['email']));
        }

        if ($request->filled('new_password')) {
            $admin->password = Hash::make($validated['new_password']);
        }

        $admin->save();

        AuditLog::record($admin, 'admin.profile_updated', $admin);

        return back()->with('success', 'Your administrator profile details have been saved successfully.');
    }
}
