<?php

use App\Http\Controllers\Learner\CertificateController;
use App\Http\Controllers\Learner\CourseController;
use App\Http\Controllers\Learner\DashboardController;
use App\Http\Controllers\Learner\EnrollmentController;
use App\Http\Controllers\Learner\EvaluationController;
use App\Http\Controllers\Learner\GradeController;
use App\Http\Controllers\Learner\LessonController;
use App\Http\Controllers\Learner\OrderController;
use App\Http\Controllers\Learner\VideoNoteController;
use Illuminate\Support\Facades\Route;

/*
| Espace apprenant
*/
Route::middleware(['auth', 'role:learner'])->prefix('learn')->name('learn.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('courses/{course}', [CourseController::class, 'show'])->name('courses.show');
    Route::post('courses/{course}/enrollment', [EnrollmentController::class, 'store'])->name('enrollments.store');
    Route::delete('courses/{course}/enrollment', [EnrollmentController::class, 'destroy'])->name('enrollments.destroy');
    Route::post('codes', [EnrollmentController::class, 'redeem'])->middleware('throttle:codes')->name('codes.redeem');

    Route::get('courses/{course}/lessons/{key}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('courses/{course}/lessons/{key}/activity', [LessonController::class, 'activity'])->name('lessons.activity');
    Route::post('courses/{course}/lessons/{key}/complete', [LessonController::class, 'complete'])->name('lessons.complete');
    Route::post('media/{media}/notes', [VideoNoteController::class, 'store'])->name('notes.store');
    Route::delete('notes/{note}', [VideoNoteController::class, 'destroy'])->name('notes.destroy');

    Route::get('evaluations', [EvaluationController::class, 'index'])->name('evaluations.index');
    Route::get('evaluations/{evaluation}', [EvaluationController::class, 'show'])->name('evaluations.show');
    Route::get('attempts/{attempt}', [EvaluationController::class, 'result'])->name('attempts.show');

    Route::get('grades', [GradeController::class, 'index'])->name('grades');
    Route::get('grades/transcript', [GradeController::class, 'transcript'])->name('grades.transcript');
    Route::post('grades/{grade}/appeals', [GradeController::class, 'appeal'])->name('grades.appeal');

    Route::get('certificates', [CertificateController::class, 'index'])->name('certificates');
    Route::get('certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificates.download');

    Route::get('orders', [OrderController::class, 'index'])->name('orders');
    Route::get('orders/{order}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');
});
