<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DuitkuCallbackController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\SuperuserApiController;
use App\Http\Controllers\WorkspaceApiController;
use Illuminate\Support\Facades\Route;

// Halaman Publik, Mode Demo Tanpa Login (0% DB Hit), Landing Page Per Laundry, & Tracking Nota Pelanggan
Route::get('/', [PublicController::class, 'landing'])->name('landing');
Route::get('/demo', [PublicController::class, 'demo'])->name('demo');
Route::get('/l/{slug}', [PublicController::class, 'tenantLanding'])->name('tenant.landing');
Route::get('/nota/{token}', [PublicController::class, 'publicTracking'])->name('public.receipt');
Route::post('/nota/{token}/feedback', [PublicController::class, 'submitPublicFeedback'])
    ->middleware('throttle:10,1')
    ->name('public.receipt.feedback');

// Callback server-to-server Duitku (tanpa login & tanpa CSRF, diverifikasi lewat signature HMAC)
Route::post('/payments/duitku/callback', DuitkuCallbackController::class)->name('payments.duitku.callback');

// Autentikasi UMKM & Superuser
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');
Route::post('/quick-login', [AuthController::class, 'quickLogin'])->name('quick.login');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->name('auth.google')->middleware('throttle:10,1');
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback')->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Workspace Windows Desktop OS & JSON API Terproteksi
Route::middleware('auth')->group(function () {
    Route::get('/onboarding', [AuthController::class, 'showOnboarding'])->name('onboarding');
    Route::post('/onboarding', [AuthController::class, 'completeOnboarding'])->name('onboarding.complete');
    Route::get('/app', [PublicController::class, 'app'])->name('workspace');

    Route::prefix('api/workspace')->group(function () {
        Route::get('/bootstrap', [WorkspaceApiController::class, 'bootstrap']);
        Route::get('/reports/ledger', [WorkspaceApiController::class, 'financialLedger']);
        Route::post('/tenant/update', [WorkspaceApiController::class, 'updateTenant']);
        Route::post('/orders', [WorkspaceApiController::class, 'createOrder']);
        Route::post('/orders/{order}/stage', [WorkspaceApiController::class, 'advanceOrderStage']);
        Route::post('/orders/{order}/pay', [WorkspaceApiController::class, 'payOrder']);
        Route::post('/orders/{order}/void', [WorkspaceApiController::class, 'voidOrder']);
        Route::post('/orders/{order}/complaints', [WorkspaceApiController::class, 'storeComplaint']);
        Route::post('/complaints/{complaint}/resolve', [WorkspaceApiController::class, 'resolveComplaint']);

        Route::post('/branches', [WorkspaceApiController::class, 'storeBranch']);
        Route::post('/branches/{branch}/update', [WorkspaceApiController::class, 'updateBranch']);
        Route::post('/branches/{branch}/delete', [WorkspaceApiController::class, 'deleteBranch']);
        Route::post('/branches/{branch}/location', [WorkspaceApiController::class, 'updateBranchLocation']);
        Route::post('/packages', [WorkspaceApiController::class, 'storePackage']);
        Route::post('/packages/{package}/update', [WorkspaceApiController::class, 'updatePackage']);
        Route::post('/packages/{package}/delete', [WorkspaceApiController::class, 'deletePackage']);
        Route::post('/customers', [WorkspaceApiController::class, 'storeCustomer']);
        Route::get('/customers/search', [WorkspaceApiController::class, 'searchCustomers']);
        Route::post('/customers/{customer}/update', [WorkspaceApiController::class, 'updateCustomer']);
        Route::post('/customers/{customer}/delete', [WorkspaceApiController::class, 'deleteCustomer']);
        Route::post('/customers/{customer}/topup', [WorkspaceApiController::class, 'topupCustomerDeposit']);
        Route::get('/customers/{customer}/deposit-history', [WorkspaceApiController::class, 'depositHistory']);

        Route::post('/deliveries/pickup', [WorkspaceApiController::class, 'storePickupTask']);
        Route::post('/deliveries/{delivery}/update', [WorkspaceApiController::class, 'updateDelivery']);
        Route::post('/deliveries/{delivery}/delete', [WorkspaceApiController::class, 'deleteDelivery']);

        Route::post('/attendance/clock', [WorkspaceApiController::class, 'clockAttendance']);
        Route::post('/attendance/manual', [WorkspaceApiController::class, 'upsertManualAttendance']);
        Route::post('/schedules', [WorkspaceApiController::class, 'storeSchedule']);
        Route::post('/schedules/{schedule}/approval', [WorkspaceApiController::class, 'approveSchedule']);
        Route::post('/schedules/{schedule}/delete', [WorkspaceApiController::class, 'deleteSchedule']);
        Route::post('/expenses', [WorkspaceApiController::class, 'storeExpense']);
        Route::post('/expenses/{expense}/update', [WorkspaceApiController::class, 'updateExpense']);
        Route::post('/expenses/{expense}/delete', [WorkspaceApiController::class, 'deleteExpense']);
        Route::post('/shifts/close-blind', [WorkspaceApiController::class, 'closeBlindShift']);

        Route::post('/staff', [WorkspaceApiController::class, 'storeStaff']);
        Route::post('/staff/{staff}/update', [WorkspaceApiController::class, 'updateStaff']);
        Route::post('/loans', [WorkspaceApiController::class, 'storeLoan']);
        Route::post('/loans/{loan}/update', [WorkspaceApiController::class, 'updateLoan']);
        Route::post('/loans/{loan}/delete', [WorkspaceApiController::class, 'deleteLoan']);
        Route::post('/loans/{loan}/pay', [WorkspaceApiController::class, 'payLoanInstallment']);
        Route::post('/payrolls/generate', [WorkspaceApiController::class, 'generatePayroll']);
        Route::post('/payrolls/{payroll}/mark-paid', [WorkspaceApiController::class, 'markPayrollPaid']);

        Route::post('/billing/invoices', [WorkspaceApiController::class, 'createSubscriptionInvoice']);
        Route::post('/billing/invoices/{invoice}/confirm', [WorkspaceApiController::class, 'confirmSubscriptionPayment']);
        Route::post('/uploads/presign', [WorkspaceApiController::class, 'presignPhotoUpload']);
        Route::post('/impersonate/leave', [WorkspaceApiController::class, 'leaveImpersonation']);
    });

    Route::prefix('api/superuser')->group(function () {
        Route::post('/tenants/{tenant}', [SuperuserApiController::class, 'updateTenant']);
        Route::get('/tenants/{tenant}/inspect', [SuperuserApiController::class, 'inspectTenant']);
        Route::post('/users/{user}/update', [SuperuserApiController::class, 'updateUser']);
        Route::post('/invoices/{invoice}/mark-paid', [SuperuserApiController::class, 'markInvoicePaid']);
        Route::post('/impersonate/{user}', [SuperuserApiController::class, 'impersonateUser']);
        Route::post('/announcements', [SuperuserApiController::class, 'storeAnnouncement']);
        Route::post('/announcements/{announcement}/update', [SuperuserApiController::class, 'updateAnnouncement']);
        Route::post('/announcements/{announcement}/delete', [SuperuserApiController::class, 'deleteAnnouncement']);
        Route::post('/guides', [SuperuserApiController::class, 'storeGuide']);
        Route::post('/guides/{guide}/update', [SuperuserApiController::class, 'updateGuide']);
        Route::post('/guides/{guide}/delete', [SuperuserApiController::class, 'deleteGuide']);
    });
});
