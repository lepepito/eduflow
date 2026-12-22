<?php

use App\Http\Controllers\Public\ApiDocsController;
use App\Http\Controllers\Public\CatalogController;
use App\Http\Controllers\Public\CheckoutController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\VerifyController;
use App\Http\Controllers\Shared\ForumController;
use App\Http\Controllers\Shared\LocaleController;
use App\Http\Controllers\Shared\MediaController;
use App\Http\Controllers\Shared\MessageController;
use App\Http\Controllers\Shared\NotificationController;
use App\Http\Controllers\Shared\StreamController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Pages publiques
*/
Route::get('/', HomeController::class)->name('home');
Route::get('catalog', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('catalog/{course}', [CatalogController::class, 'show'])->name('catalog.show');
Route::put('locale', LocaleController::class)->name('locale.update');
Route::get('api/docs', ApiDocsController::class)->name('docs.api');

// Vérification d'un certificat, limitée en débit contre l'énumération (§8).
Route::middleware('throttle:verify')->group(function () {
    Route::get('verify', [VerifyController::class, 'index'])->name('certificates.lookup');
    Route::post('verify', [VerifyController::class, 'file'])->name('certificates.file');
    Route::get('verify/{token}', [VerifyController::class, 'show'])->name('certificates.verify');
});

Route::post('webhooks/payments', [CheckoutController::class, 'webhook'])->name('webhooks.payments');

/*
| Pages communes à tous les utilisateurs connectés
*/
Route::middleware('auth')->group(function () {
    Route::get('dashboard', fn (Request $request) => redirect()->route($request->user()->mainRole()->home()))->name('dashboard');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::prefix('messages')->name('messages.')->controller(MessageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:messages')->name('store');
        Route::get('contacts', 'contacts')->name('contacts');
        Route::get('{conversation}', 'show')->whereNumber('conversation')->name('show');
        Route::post('{conversation}', 'reply')->middleware('throttle:messages')->whereNumber('conversation')->name('reply');
        Route::post('{conversation}/read', 'read')->name('read');
    });

    Route::get('media/{media}', [MediaController::class, 'show'])->middleware('signed')->name('media.show');
    Route::get('media/{media}/stream/{file}', StreamController::class)->middleware('signed')->where('file', 'master|\d{3,4}p\.(m3u8|mp4)')->name('media.stream');
    Route::get('images/{media}', [MediaController::class, 'image'])->name('media.image');

    Route::prefix('checkout')->name('checkout.')->controller(CheckoutController::class)->group(function () {
        Route::get('courses/{course}', 'course')->name('course');
        Route::get('offers/{offer}', 'offer')->name('offer');
        Route::post('/', 'place')->name('place');
        Route::get('orders/{order}/pay', 'simulated')->name('simulated');
        Route::post('orders/{order}/pay', 'simulate')->name('simulate');
    });

    Route::prefix('courses/{course}/forum')->name('forum.')->controller(ForumController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{thread}', 'show')->name('show');
        Route::post('{thread}/posts', 'reply')->name('reply');
        Route::put('{thread}', 'moderate')->name('moderate');
        Route::post('{thread}/posts/{post}/vote', 'vote')->name('vote');
        Route::post('{thread}/posts/{post}/solution', 'solution')->name('solution');
        Route::post('{thread}/posts/{post}/hide', 'hide')->name('hide');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/learn.php';
require __DIR__.'/exam.php';
require __DIR__.'/teach.php';
require __DIR__.'/live.php';
require __DIR__.'/manage.php';

// Une adresse inconnue passe quand même par la session : la page d'erreur garde le menu de la personne.
Route::fallback(fn () => abort(404));
