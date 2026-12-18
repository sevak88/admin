<?php

use Illuminate\Support\Facades\Route;
use WebtopUs\Admin\Http\Controllers\EmailVerificationController;
use WebtopUs\Admin\Http\Controllers\LocaleController;
use WebtopUs\Admin\Http\Controllers\LoginController;
use WebtopUs\Admin\Http\Controllers\ManifestController;
use WebtopUs\Admin\Http\Controllers\PasswordResetController;
use WebtopUs\Admin\Http\Controllers\RegisterController;
use WebtopUs\Admin\Http\Controllers\TwoFactorChallengeController;
use WebtopUs\Admin\Http\Middleware\AuthenticateAdmin;
use WebtopUs\Admin\Http\Middleware\AuthenticateAdminSession;

Route::post('locale', LocaleController::class)->name('locale.update');

Route::get('manifest.webmanifest', ManifestController::class)->name('manifest');

Route::get('login', [LoginController::class, 'create'])->name('login');
Route::post('login', [LoginController::class, 'store'])->name('login.store');
Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:20,1')->name('two-factor.verify');
Route::post('two-factor-challenge/resend', [TwoFactorChallengeController::class, 'resend'])->middleware('throttle:6,1')->name('two-factor.resend');

Route::get('register', [RegisterController::class, 'create'])->name('register');
Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:10,1')->name('register.store');

Route::get('forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
Route::post('forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');

Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

Route::middleware([AuthenticateAdmin::class, AuthenticateAdminSession::class])->group(function (): void {
    Route::get('email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});
