<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Manager;
use App\Http\Controllers\Proctor\RoomController;
use App\Http\Controllers\Shared\ActivityController;
use Illuminate\Support\Facades\Route;

/*
| Surveillance d'examen : le surveillant de la salle, ou un responsable de l'établissement.
*/
Route::middleware(['auth', 'role:proctor|manager|trainer'])->prefix('proctor')->name('proctor.')->controller(RoomController::class)->group(function () {
    Route::get('/', 'index')->middleware('role:proctor|trainer')->name('dashboard');

    Route::middleware('can:proctor,room')->prefix('rooms/{room}')->name('rooms.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('state', 'state')->name('state');
        Route::post('time', 'time')->name('time');
        Route::post('messages', 'message')->name('message');
        Route::post('submit', 'submit')->name('submit');
    });
});

/*
| Responsable pédagogique
*/
Route::middleware(['auth', 'role:manager'])->prefix('manage')->name('manage.')->group(function () {
    Route::get('/', Manager\DashboardController::class)->name('dashboard');
    Route::get('export', [Manager\DashboardController::class, 'export'])->name('export');

    Route::controller(Manager\ProgramController::class)->group(function () {
        Route::get('programs', 'index')->name('programs.index');
        Route::post('programs', 'store')->name('programs.store');
        Route::put('programs/{program}', 'update')->name('programs.update');
        Route::post('programs/{program}/semesters', 'storeSemester')->name('semesters.store');
        Route::put('semesters/attach', 'attach')->name('semesters.attach');
    });

    Route::get('exams', [Manager\ExamController::class, 'index'])->name('exams.index');
    Route::put('exams/{evaluation}', [Manager\ExamController::class, 'schedule'])->name('exams.schedule');

    Route::controller(Manager\JuryController::class)->prefix('jury')->name('jury.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('grades/{grade}', 'rectify')->name('rectify');
        Route::put('flags/{flag}', 'flag')->name('flag');
        Route::get('{course}/export/{evaluation?}', 'export')->name('export');
        Route::post('{course}/validate/{evaluation?}', 'validateGrades')->name('validate');
        Route::post('{course}/publish/{evaluation?}', 'publish')->name('publish');
        Route::get('{course}/{evaluation?}', 'show')->name('show');
    });

    Route::get('appeals', [Manager\AppealController::class, 'index'])->name('appeals.index');
    Route::put('appeals/{appeal}', [Manager\AppealController::class, 'update'])->name('appeals.update');

    Route::get('certificates', [Manager\CertificateController::class, 'index'])->name('certificates.index');
    Route::post('certificates/{certificate}/revoke', [Manager\CertificateController::class, 'revoke'])->name('certificates.revoke');

    Route::get('announcements', [Manager\AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements', [Manager\AnnouncementController::class, 'store'])->name('announcements.store');
    Route::delete('announcements/{announcement}', [Manager\AnnouncementController::class, 'destroy'])->name('announcements.destroy');

    Route::get('activity', ActivityController::class)->name('activity');

    Route::get('settings', [Manager\SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [Manager\SettingsController::class, 'update'])->name('settings.update');
});

/*
| Administrateur de la plateforme : tous les établissements
*/
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');

    Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::post('users', [Admin\UserController::class, 'store'])->name('users.store');
    Route::put('users/{user}', [Admin\UserController::class, 'update'])->name('users.update');

    Route::post('institutions', [Admin\InstitutionController::class, 'store'])->name('institutions.store');
    Route::put('institutions/{institution}', [Admin\InstitutionController::class, 'update'])->name('institutions.update');

    Route::controller(Admin\CommerceController::class)->prefix('commerce')->name('commerce.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('offers', 'storeOffer')->name('offers.store');
        Route::put('offers/{offer}', 'toggleOffer')->name('offers.toggle');
        Route::post('coupons', 'storeCoupon')->name('coupons.store');
        Route::delete('coupons/{coupon}', 'destroyCoupon')->name('coupons.destroy');
    });

    Route::get('activity', ActivityController::class)->name('activity');
});
