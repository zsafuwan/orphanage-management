<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BillplzPaymentController;
use App\Http\Controllers\CareRecordController;
use App\Http\Controllers\DevelopmentRevisionController;
use App\Http\Controllers\DonationRecordController;
use App\Http\Controllers\InventoryRecordController;
use App\Http\Controllers\PortalProfileController;
use App\Http\Controllers\StaffVolunteerRecordController;
use App\Http\Controllers\WelfareRequestRecordController;
use App\Http\Middleware\CareAccess;
use App\Http\Middleware\EnsurePortalRole;
use Illuminate\Support\Facades\Route;

Route::middleware(CareAccess::class)->group(function () {
    Route::get('/care-data', [CareRecordController::class, 'snapshot']);
    Route::get('/care-data/child/{child}/photo', [CareRecordController::class, 'photo'])->whereNumber('child');
    Route::post('/care-data/child/{child}/photo', [CareRecordController::class, 'updatePhoto'])->whereNumber('child');
    Route::delete('/care-data/child/{child}', [CareRecordController::class, 'deleteChild'])->whereNumber('child');
    Route::post('/care-data/paper', [CareRecordController::class, 'paper']);
    Route::post('/care-data/intake', [CareRecordController::class, 'intake']);
    Route::post('/care-data/{resource}', [CareRecordController::class, 'save']);
});

Route::prefix('staff-volunteer-data')->group(function () {
    Route::get('/', [StaffVolunteerRecordController::class, 'snapshot']);
    Route::get('/staff/{staff}/resume', [StaffVolunteerRecordController::class, 'resume'])->whereNumber('staff')->name('staff.resume.show');
    Route::post('/personnel', [StaffVolunteerRecordController::class, 'personnel']);
    Route::post('/shift', [StaffVolunteerRecordController::class, 'shift']);
    Route::post('/attendance', [StaffVolunteerRecordController::class, 'attendance']);
    Route::post('/credential', [StaffVolunteerRecordController::class, 'credential']);
    Route::post('/event', [StaffVolunteerRecordController::class, 'event']);
    Route::put('/{resource}/{id}', [StaffVolunteerRecordController::class, 'update'])->whereNumber('id');
    Route::delete('/{resource}/{id}', [StaffVolunteerRecordController::class, 'destroy'])->whereNumber('id');
    Route::post('/{resource}', [StaffVolunteerRecordController::class, 'save']);
});

Route::prefix('donation-data')->group(function () {
    Route::get('/', [DonationRecordController::class, 'snapshot']);
    Route::post('/donor', [DonationRecordController::class, 'registerDonor']);
    Route::post('/contribution', [DonationRecordController::class, 'recordContribution']);
    Route::post('/{resource}', [DonationRecordController::class, 'save']);
});

Route::prefix('inventory-data')->group(function () {
    Route::get('/', [InventoryRecordController::class, 'snapshot']);
    Route::post('/item', [InventoryRecordController::class, 'addItem']);
    Route::delete('/item/{itemId}', [InventoryRecordController::class, 'deleteItem'])->whereNumber('itemId');
    Route::post('/adjust', [InventoryRecordController::class, 'adjustCount']);
    Route::post('/receipt', [InventoryRecordController::class, 'receiveStock']);
    Route::post('/issue', [InventoryRecordController::class, 'issueStock']);
    Route::post('/supplier', [InventoryRecordController::class, 'registerSupplier']);
    Route::post('/{resource}', [InventoryRecordController::class, 'save']);
});

Route::prefix('welfare-data')->group(function () {
    Route::get('/', [WelfareRequestRecordController::class, 'snapshot']);
    Route::post('/request', [WelfareRequestRecordController::class, 'submitRequest']);
    Route::post('/decision', [WelfareRequestRecordController::class, 'decideRequest']);
    Route::post('/receive', [WelfareRequestRecordController::class, 'receiveRequest']);
    Route::post('/user', [WelfareRequestRecordController::class, 'registerUser']);
    Route::post('/notifications/read', [WelfareRequestRecordController::class, 'markNotificationsRead']);
    Route::post('/{resource}', [WelfareRequestRecordController::class, 'save']);
});

if (app()->environment('local')) {
    Route::get('/__development/revision', DevelopmentRevisionController::class)
        ->name('development.revision');
}

Route::view('/', 'home')->name('home');
Route::view('/volunteer', 'volunteer-home')->name('volunteer.home');
Route::get('/donate', [BillplzPaymentController::class, 'showDonateForm'])->name('donate');
Route::post('/payments/billplz/bills', [BillplzPaymentController::class, 'createBill'])->name('billplz.create');
Route::post('/payments/billplz/callback', [BillplzPaymentController::class, 'callback'])->name('billplz.callback');
Route::get('/payments/billplz/redirect', [BillplzPaymentController::class, 'redirect'])->name('billplz.redirect');
Route::post('/payments/billplz/welfare/bills', [BillplzPaymentController::class, 'createWelfareBill'])->name('billplz.welfare.create');
Route::post('/payments/billplz/welfare/callback', [BillplzPaymentController::class, 'welfareCallback'])->name('billplz.welfare.callback');
Route::get('/payments/billplz/welfare/redirect', [BillplzPaymentController::class, 'welfareRedirect'])->name('billplz.welfare.redirect');

// Admin Portal Routes
Route::middleware(['auth', EnsurePortalRole::class.':admin'])->group(function () {
    Route::view('/dashboard', 'portal.dashboard')->name('dashboard');
    Route::view('/dashboard/admin', 'portal.dashboard')->name('dashboard.admin');
    Route::view('/child-welfare', 'portal.child-welfare')->name('child-welfare');
    Route::view('/welfare-requests', 'portal.welfare-requests')->name('welfare-requests');
    Route::view('/staff-volunteers', 'portal.staff-volunteers')->name('staff-volunteers');
    Route::view('/donations', 'portal.donations')->name('donations');
    Route::view('/register-admin', 'portal.register')->name('register.admin');
    Route::view('/register-director', 'portal.register-director')->name('register.director');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs');
    Route::get('/audit-logs/data', [AuditLogController::class, 'data'])->name('audit-logs.data');
    Route::get('/profile', [PortalProfileController::class, 'show'])->name('profile');
});

// Staff Portal Routes
Route::middleware(['auth', EnsurePortalRole::class.':staff'])->group(function () {
    Route::view('/dashboard/staff', 'portal.staff-child-welfare')->name('dashboard.staff');
    Route::view('/staff/child-welfare', 'portal.staff-child-welfare')->name('staff.child-welfare');
    Route::view('/staff/inventory', 'portal.staff-inventory')->name('staff.inventory');
    Route::view('/inventory/staff', 'portal.staff-inventory')->name('inventory.staff');
    Route::view('/staff/welfare-requests', 'portal.staff-welfare-requests')->name('staff.welfare-requests');
    Route::view('/welfare-requests/staff', 'portal.staff-welfare-requests')->name('welfare-requests.staff');
    Route::view('/staff/staff-volunteers', 'portal.staff-volunteers')->name('staff.staff-volunteers');
    Route::view('/staff/volunteers', 'portal.staff-volunteers')->name('staff.volunteers');
    Route::view('/staff-volunteers/staff', 'portal.staff-volunteers')->name('staff-volunteers.staff');
    Route::view('/staff/donations', 'portal.staff-donations')->name('staff.donations');
    Route::view('/donations/staff', 'portal.staff-donations')->name('donations.staff');
    Route::view('/staff/events', 'portal.staff-events')->name('staff.events');
    Route::view('/events', 'portal.staff-events')->name('events');
    Route::get('/staff/profile', [PortalProfileController::class, 'staff'])->name('staff.profile');
    Route::get('/profile/staff', [PortalProfileController::class, 'staff'])->name('profile.staff');
});

Route::middleware('auth')->prefix('portal/profile')->name('portal.profile.')->group(function () {
    Route::post('/update', [PortalProfileController::class, 'update'])->name('update');
    Route::post('/password', [PortalProfileController::class, 'updatePassword'])->name('password');
    Route::post('/shift', [PortalProfileController::class, 'updateShift'])->name('shift');
    Route::post('/resume', [PortalProfileController::class, 'uploadResume'])->name('resume.upload');
    Route::delete('/resume', [PortalProfileController::class, 'deleteResume'])->name('resume.delete');
});

// Orphanage Director Portal Routes
Route::middleware(['auth', EnsurePortalRole::class.':director'])->prefix('director')->name('director.')->group(function () {
    Route::view('/', 'portal.director.dashboard')->name('dashboard');
    Route::view('/dashboard', 'portal.director.dashboard')->name('dashboard.index');
    Route::view('/inventory-requests', 'portal.director.inventory-requests')->name('inventory-requests');
    Route::view('/welfare-requests', 'portal.director.welfare-requests')->name('welfare-requests');
    Route::view('/medical-records', 'portal.director.medical-records')->name('medical-records');
    Route::view('/children-education', 'portal.director.children-education')->name('children-education');
    Route::view('/staff-volunteers', 'portal.director.staff-volunteers')->name('staff-volunteers');
    Route::view('/donations', 'portal.director.donations')->name('donations');
    Route::get('/profile', [PortalProfileController::class, 'director'])->name('profile');
    Route::view('/register-staff', 'portal.director.register-staff')->name('register-staff');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Authenticated endpoints for future backend integration
});

require __DIR__.'/settings.php';
