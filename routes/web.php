<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DuitkuCallbackController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServicePackageController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SuperuserApiController;
use App\Http\Controllers\WorkspaceApiController;
use Illuminate\Support\Facades\Route;

// Halaman Publik, Mode Demo Tanpa Login (0% DB Hit), Landing Page Per Laundry, & Tracking Nota Pelanggan
Route::get('/', [PublicController::class, 'landing'])->name('landing');
Route::get('/sitemap.xml', [PublicController::class, 'sitemap'])->name('sitemap');
Route::get('/demo', [PublicController::class, 'demo'])->name('demo');
Route::view('/syarat', 'legal.terms')->name('legal.terms');
Route::view('/privasi', 'legal.privacy')->name('legal.privacy');
Route::get('/l/{slug}', [PublicController::class, 'tenantLanding'])->name('tenant.landing');
Route::get('/nota/{token}', [PublicController::class, 'publicTracking'])->name('public.receipt');
Route::get('/qris/{branchId}/{key}', [PublicController::class, 'branchQris'])->whereNumber('branchId')->where('key', '[a-f0-9]{20}')->name('branch.qris');
Route::post('/nota/{token}/feedback', [PublicController::class, 'submitPublicFeedback'])
    ->middleware('throttle:10,1')
    ->name('public.receipt.feedback');

// Callback server-to-server Duitku (tanpa login & tanpa CSRF, diverifikasi lewat signature HMAC)
Route::post('/payments/duitku/callback', DuitkuCallbackController::class)->name('payments.duitku.callback');

// Autentikasi UMKM & Superuser
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:15,1', 'recaptcha:login']);
Route::post('/quick-login', [AuthController::class, 'quickLogin'])->name('quick.login');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware(['throttle:10,1', 'recaptcha:register']);
Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->name('auth.google')->middleware('throttle:10,1');
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback')->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email')->middleware(['throttle:6,1', 'recaptcha:forgot_password']);
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update')->middleware('throttle:6,1');
});

// Workspace Windows Desktop OS & JSON API Terproteksi
Route::middleware('auth')->group(function () {
    Route::get('/onboarding', [AuthController::class, 'showOnboarding'])->name('onboarding');
    Route::post('/onboarding', [AuthController::class, 'completeOnboarding'])->name('onboarding.complete');
    Route::get('/app', [PublicController::class, 'app'])->name('workspace');

    Route::prefix('api/workspace')->group(function () {
        Route::get('/bootstrap', [WorkspaceApiController::class, 'bootstrap']);
        Route::get('/reports/ledger', [ReportController::class, 'financialLedger']);
        Route::post('/tenant/update', [WorkspaceApiController::class, 'updateTenant']);
        Route::post('/orders', [OrderController::class, 'createOrder']);
        Route::post('/orders/{order}/update', [OrderController::class, 'updateOrder']);
        Route::post('/orders/{order}/stage', [OrderController::class, 'advanceOrderStage']);
        Route::post('/orders/{order}/pay', [OrderController::class, 'payOrder']);
        Route::post('/orders/{order}/void', [OrderController::class, 'voidOrder']);
        Route::post('/orders/{order}/complaints', [OrderController::class, 'storeComplaint']);
        Route::post('/complaints/{complaint}/resolve', [OrderController::class, 'resolveComplaint']);

        Route::post('/branches', [BranchController::class, 'storeBranch']);
        Route::post('/branches/{branch}/update', [BranchController::class, 'updateBranch']);
        Route::post('/branches/{branch}/delete', [BranchController::class, 'deleteBranch']);
        Route::post('/branches/{branch}/location', [BranchController::class, 'updateBranchLocation']);
        Route::post('/packages', [ServicePackageController::class, 'storePackage']);
        Route::post('/packages/{package}/update', [ServicePackageController::class, 'updatePackage']);
        Route::post('/packages/{package}/delete', [ServicePackageController::class, 'deletePackage']);
        Route::post('/customers', [CustomerController::class, 'storeCustomer']);
        Route::get('/customers/search', [CustomerController::class, 'searchCustomers']);
        Route::post('/customers/{customer}/update', [CustomerController::class, 'updateCustomer']);
        Route::post('/customers/{customer}/delete', [CustomerController::class, 'deleteCustomer']);
        Route::post('/customers/{customer}/topup', [CustomerController::class, 'topupCustomerDeposit']);
        Route::get('/customers/{customer}/deposit-history', [CustomerController::class, 'depositHistory']);

        Route::post('/deliveries/pickup', [DeliveryController::class, 'storePickupTask']);
        Route::post('/deliveries/{delivery}/update', [DeliveryController::class, 'updateDelivery']);
        Route::post('/deliveries/{delivery}/delete', [DeliveryController::class, 'deleteDelivery']);

        Route::post('/attendance/clock', [AttendanceController::class, 'clockAttendance']);
        Route::post('/attendance/manual', [AttendanceController::class, 'upsertManualAttendance']);
        Route::post('/schedules', [AttendanceController::class, 'storeSchedule']);
        Route::post('/schedules/{schedule}/approval', [AttendanceController::class, 'approveSchedule']);
        Route::post('/schedules/{schedule}/delete', [AttendanceController::class, 'deleteSchedule']);
        Route::post('/expenses', [ExpenseController::class, 'storeExpense']);
        Route::post('/expenses/{expense}/update', [ExpenseController::class, 'updateExpense']);
        Route::post('/expenses/{expense}/delete', [ExpenseController::class, 'deleteExpense']);
        Route::post('/shifts/close-blind', [ExpenseController::class, 'closeBlindShift']);

        Route::post('/staff', [StaffController::class, 'storeStaff']);
        Route::post('/staff/{staff}/update', [StaffController::class, 'updateStaff']);
        Route::post('/loans', [StaffController::class, 'storeLoan']);
        Route::post('/loans/{loan}/update', [StaffController::class, 'updateLoan']);
        Route::post('/loans/{loan}/delete', [StaffController::class, 'deleteLoan']);
        Route::post('/loans/{loan}/pay', [StaffController::class, 'payLoanInstallment']);
        Route::post('/payrolls/generate', [StaffController::class, 'generatePayroll']);
        Route::post('/payrolls/{payroll}/mark-paid', [StaffController::class, 'markPayrollPaid']);

        Route::post('/billing/invoices', [BillingController::class, 'createSubscriptionInvoice']);
        Route::post('/billing/invoices/{invoice}/confirm', [BillingController::class, 'confirmSubscriptionPayment']);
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
