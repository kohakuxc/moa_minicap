<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminAppointmentController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ClinicalController;
use App\Http\Controllers\ConsultationController;
use App\Http\Controllers\DispensingController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LabOrderController;
use App\Http\Controllers\MasterPatientRecordsController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientRecordsController;
use App\Http\Controllers\PrescriptionRecordsController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\SchedulingController;
use App\Http\Controllers\StaffManagementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/eyewear', [PatientController::class, 'eyewear'])->name('patient.eyewear');
Route::get('/care-services', [PatientController::class, 'careServices'])->name('patient.care-services');

Route::get('/appointment-calendar', [AppointmentController::class, 'calendar'])
    ->name('appointments.calendar');

Route::get('/login', fn () => redirect('/'))->name('login');
Route::get('/register', function () {
    session()->reflash();

    return redirect('/?register=1');
})->middleware('guest')->name('register');

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('guest')
    ->name('auth.register');
Route::get('/register/verify', [AuthController::class, 'showPendingVerification'])
    ->middleware('guest')
    ->name('registration.verify.notice');
Route::get('/register/verify-email/{token}/{emailToken}', [AuthController::class, 'verifyPendingEmail'])
    ->middleware(['guest', 'signed', 'throttle:10,1'])
    ->name('registration.verify-email');
Route::post('/register/verify-email-otp', [AuthController::class, 'verifyPendingEmailOtp'])
    ->middleware(['guest', 'throttle:20,1,verify-email-otp'])
    ->name('registration.verify-email-otp');
Route::post('/register/verify-otp', [AuthController::class, 'verifyPendingOtp'])
    ->middleware(['guest', 'throttle:20,1,verify-sms-otp'])
    ->name('registration.verify-otp');
Route::post('/register/resend-otp', [AuthController::class, 'resendPendingOtp'])
    ->middleware(['guest', 'throttle:6,1,resend-sms-otp'])
    ->name('registration.resend-otp');
Route::post('/register/resend-email', [AuthController::class, 'resendPendingEmail'])
    ->middleware(['guest', 'throttle:6,1,resend-email'])
    ->name('registration.resend-email');
Route::post('/register/cancel', [AuthController::class, 'cancelPendingRegistration'])
    ->middleware('guest')
    ->name('registration.cancel');
Route::get('/register/status', [AuthController::class, 'registrationStatus'])
    ->middleware('throttle:120,1,registration-status')
    ->name('registration.status');
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('guest')
    ->name('auth.login');
Route::post('/auth/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('auth.logout');
Route::get('/auth/session-status', [AuthController::class, 'sessionStatus'])
    ->name('auth.session-status');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
    ->middleware('guest')
    ->name('password.email');
Route::get('/forgot-password', function () {
    session()->reflash();

    return redirect('/?forgot-password=1');
})->middleware('guest')->name('password.request');
Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->middleware('guest')->name('password.reset');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
    ->middleware('guest')
    ->name('password.update');
Route::get('/email/verify', fn () => view('auth.verify-email'))
    ->middleware('auth')->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
Route::post('/email/verify-otp', [AuthController::class, 'verifyEmailOtp'])
    ->middleware(['auth', 'throttle:10,1,verify-user-email-otp'])->name('verification.verify-otp');
Route::post('/email/verification-notification', [AuthController::class, 'sendVerification'])
    ->middleware(['auth', 'throttle:6,1'])->name('verification.send');

// Authenticated Patient Portal Routes
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/profile/create', [PatientController::class, 'createProfile'])->name('profile.create');
    Route::get('/profile', [PatientController::class, 'profile'])->name('patient.profile');
    Route::get('/dashboard', [PatientController::class, 'dashboard'])->name('dashboard');
    Route::get('/appointments/create', [PatientController::class, 'createAppointment'])->name('patient.appointments.create');
    Route::get('/appointments/upcoming', [PatientController::class, 'upcomingAppointments'])->name('patient.appointments.upcoming');
    Route::get('/prescriptions', [PatientController::class, 'prescriptions'])->name('patient.prescriptions');
    Route::get('/prescriptions/{prescription}/print', [PatientController::class, 'printPrescription'])->name('patient.prescriptions.print');
    Route::get('/appointments/history', [PatientController::class, 'visitHistory'])->name('patient.appointments.history');
    Route::post('/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::post('/appointments/follow-ups/{recallAlert}/book', [PatientController::class, 'bookFollowUp'])->name('patient.follow-ups.book');
    Route::get('/appointment-slots', [AppointmentController::class, 'slots'])->name('appointments.slots');
    Route::patch('/profile', [PatientController::class, 'updateProfile'])->name('profile.update');
    Route::delete('/appointments/{appointment}', [PatientController::class, 'cancelAppointment'])->name('appointments.cancel');
    Route::post('/notifications/{notification}/read', [PatientController::class, 'markNotificationRead'])->name('patient.notifications.read');
    Route::post('/notifications/read-all', [PatientController::class, 'markAllNotificationsRead'])->name('patient.notifications.read-all');
});

// Admin & Staff Internal Clinic Routes
Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function (): void {
    // 1. Executive Dashboard & Analytics (Admin & Receptionist only)
    Route::middleware('staff:receptionist,admin')->group(function (): void {
        Route::get('/', [AdminController::class, 'index'])->name('dashboard');
        Route::post('/recalls/trigger', function (Request $request) {
            Artisan::call('clinic:send-recalls');
            return back()->with('success', 'Automated recall scan executed. Patients due for annual exams or contact lens refills have been notified.');
        })->name('recalls.trigger');
    });

    Route::post('/availability', [AdminController::class, 'storeAvailability'])->name('availability.store');
    Route::post('/patients/{user}/prescriptions', [AdminController::class, 'storePrescription'])->name('prescriptions.store');

    // 1b. Dedicated Appointments Module
    Route::prefix('appointments')->name('appointments.')->group(function (): void {
        Route::get('/', [AdminAppointmentController::class, 'index'])->name('index');
        Route::get('/requests', [AdminAppointmentController::class, 'requests'])->name('requests');
        Route::patch('/{appointment}', [AdminAppointmentController::class, 'update'])->name('update');
    });

    // 2. Governance — Master Scheduling (Admin only)
    Route::middleware('staff:admin')->group(function (): void {
        Route::get('/scheduling', [SchedulingController::class, 'index'])->name('scheduling');
        Route::post('/scheduling/weekly-schedule', [SchedulingController::class, 'updateWeeklySchedule'])->name('scheduling.weekly.update');
        Route::post('/scheduling/closed-dates', [SchedulingController::class, 'storeClosedDate'])->name('scheduling.closed-dates.store');
        Route::delete('/scheduling/closed-dates/{closedDate}', [SchedulingController::class, 'destroyClosedDate'])->name('scheduling.closed-dates.destroy');
        Route::post('/scheduling/leave', [SchedulingController::class, 'storeLeaveBlock'])->name('leave.store');
        Route::delete('/scheduling/leave/{leaveBlock}', [SchedulingController::class, 'destroyLeaveBlock'])->name('leave.destroy');
        Route::post('/scheduling/services', [SchedulingController::class, 'storeService'])->name('services.store');
        Route::patch('/scheduling/services/{service}/toggle', [SchedulingController::class, 'toggleService'])->name('services.toggle');
        Route::post('/scheduling/consultation-fee', [SchedulingController::class, 'updateConsultationFee'])->name('scheduling.consultation-fee.update');
    });

    // 2b. Clinical Follow-Ups, Clinical EHR & Optometry Consultation Modules (Optometrist / Admin only)
    Route::middleware('staff:optometrist,doctor,admin')->group(function (): void {
        Route::prefix('appointments/follow-ups')->name('appointments.follow-ups')->group(function (): void {
            Route::get('/', [FollowUpController::class, 'index']);
            Route::post('/', [FollowUpController::class, 'store'])->name('.store');
            Route::patch('/{recallAlert}', [FollowUpController::class, 'update'])->name('.update');
            Route::post('/{recallAlert}/schedule', [FollowUpController::class, 'schedule'])->name('.schedule');
            Route::post('/{recallAlert}/remind', [FollowUpController::class, 'remind'])->name('.remind');
        });

        // 3. Clinical EHR & Digital Prescription Builder (Optometrist)
        Route::get('/clinical', [ClinicalController::class, 'index'])->name('clinical');
        Route::post('/clinical/examinations', [ClinicalController::class, 'storeExamination'])->name('examinations.store');

        // 3b. Optometry Consultation Form Module (Optometrist & Admin)
        Route::prefix('consultations')->name('consultations.')->group(function (): void {
            Route::get('/', [ConsultationController::class, 'index'])->name('index');
            Route::post('/start/{queueTicket}', [ConsultationController::class, 'start'])->name('start');
            Route::post('/', [ConsultationController::class, 'store'])->name('store');
            Route::get('/{consultation}', [ConsultationController::class, 'show'])->name('show');
            Route::patch('/{consultation}', [ConsultationController::class, 'update'])->name('update');
            Route::get('/{consultation}/print', [ConsultationController::class, 'print'])->name('print');
        });
    });

    // 4. Front-Desk & Queue Management (Executive & Desk — Receptionist & Admin only)
    Route::middleware('staff:receptionist,admin')->group(function (): void {
        Route::get('/queue', [QueueController::class, 'index'])->name('queue');
        Route::post('/queue/walk-in', [QueueController::class, 'generateWalkIn'])->name('queue.walk-in');
        Route::patch('/queue/ticket/{ticket}', [QueueController::class, 'updateTicketStatus'])->name('queue.ticket.update');
        Route::get('/live-queue', [QueueController::class, 'liveBoard'])->name('live-queue');
    });
    Route::post('/queue/arrive/{appointment}', [QueueController::class, 'markArrived'])->name('queue.arrive');
    Route::post('/queue/check-in/{appointment}', [QueueController::class, 'checkInAppointment'])->name('queue.check-in');

    // 5. Optical Dispensing & POS (Receptionist)
    Route::get('/dispensing', [DispensingController::class, 'index'])->name('dispensing');
    Route::post('/dispensing/frames', [DispensingController::class, 'storeFrame'])->name('dispensing.frames.store');
    Route::patch('/dispensing/frames/{frame}/adjust', [DispensingController::class, 'adjustStock'])->name('dispensing.frames.adjust');
    Route::post('/dispensing/checkout', [DispensingController::class, 'checkout'])->name('dispensing.checkout');

    // 5b. Dedicated Inventory & Stock Control Module
    Route::prefix('inventory')->name('inventory.')->group(function (): void {
        Route::get('/', [InventoryController::class, 'index'])->name('index');
        Route::get('/alerts', [InventoryController::class, 'alerts'])->name('alerts');
        Route::get('/export-monthly', [InventoryController::class, 'exportMonthlyCsv'])->name('export-monthly');
        Route::post('/frames', [InventoryController::class, 'storeFrame'])->name('frames.store');
        Route::patch('/frames/{frame}/pricing', [InventoryController::class, 'updateFramePricing'])->name('frames.pricing');
        Route::delete('/frames/{frame}', [InventoryController::class, 'archiveFrame'])->name('frames.archive');
        Route::post('/items', [InventoryController::class, 'storeItem'])->name('items.store');
        Route::patch('/items/{inventoryItem}/pricing', [InventoryController::class, 'updateItemPricing'])->name('items.pricing');
        Route::delete('/items/{inventoryItem}', [InventoryController::class, 'archiveItem'])->name('items.archive');
        Route::post('/movements', [InventoryController::class, 'storeMovement'])->name('movements.store');
        Route::post('/cycle-count', [InventoryController::class, 'recordCycleCount'])->name('cycle-count');
        Route::post('/suppliers', [InventoryController::class, 'storeSupplier'])->name('suppliers.store');
        Route::post('/purchase-orders', [InventoryController::class, 'storePurchaseOrder'])->name('purchase-orders.store');
        Route::post('/purchase-orders/{purchaseOrder}/receive', [InventoryController::class, 'receivePurchaseOrder'])->name('purchase-orders.receive');
    });

    // 6. Optical Lab Vendor Pipeline
    Route::get('/lab-orders', [LabOrderController::class, 'index'])->name('lab-orders');
    Route::patch('/lab-orders/{labOrder}/status', [LabOrderController::class, 'updateStatus'])->name('lab-orders.status');
    Route::post('/lab-orders/{labOrder}/email-supplier', [LabOrderController::class, 'emailSupplier'])->name('lab-orders.email-supplier');

    // 7. Billing & Invoices Governance
    Route::get('/billing', [BillingController::class, 'index'])->name('billing');
    Route::get('/billing/{invoice}/receipt', [BillingController::class, 'printReceipt'])->name('billing.receipt');
    Route::get('/billing/{invoice}/gcash-receipt', [BillingController::class, 'showGcashReceipt'])->name('billing.gcash-receipt');
    Route::post('/billing/{invoice}/collect-balance', [BillingController::class, 'collectBalance'])->name('billing.collect-balance');
    Route::post('/billing/reconcile', [BillingController::class, 'reconcileDaily'])->name('billing.reconcile');
    Route::post('/billing/refund/{invoice}', [BillingController::class, 'approveRefund'])->name('billing.refund');

    // 7b. Records Module (Patients, Patient Records, Prescriptions, Audit Logs)
    Route::prefix('patients')->name('patients.')->group(function (): void {
        Route::get('/', [PatientRecordsController::class, 'index'])->name('index');
        Route::get('/{user}', [PatientRecordsController::class, 'show'])->name('show');
    });
    Route::prefix('patient-records')->name('patient-records.')->group(function (): void {
        Route::get('/', [MasterPatientRecordsController::class, 'index'])->name('index');
        Route::get('/export', [MasterPatientRecordsController::class, 'export'])->name('export');
    });
    Route::get('/prescriptions', [PrescriptionRecordsController::class, 'index'])->name('prescriptions.index');
    Route::get('/prescriptions/{prescription}/print', [PrescriptionRecordsController::class, 'print'])->name('prescriptions.print');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');

    // 9. Staff & Administrator Governance
    Route::get('/staff', [StaffManagementController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffManagementController::class, 'store'])->name('staff.store');
    Route::patch('/staff/{user}', [StaffManagementController::class, 'update'])->name('staff.update');
    Route::patch('/staff/{user}/archive', [StaffManagementController::class, 'archive'])->name('staff.archive');
    Route::patch('/staff/{user}/restore', [StaffManagementController::class, 'restore'])->name('staff.restore');
    Route::patch('/staff/{user}/revoke', [StaffManagementController::class, 'archive'])->name('staff.revoke');

    // 10. Administrator Self-Profile & Security
    Route::get('/profile', [StaffManagementController::class, 'profile'])->name('profile');
    Route::patch('/profile', [StaffManagementController::class, 'updateProfile'])->name('profile.update');
});
