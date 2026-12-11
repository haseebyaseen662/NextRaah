<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdmissionDashboardController;
use App\Http\Controllers\AnnouncementsController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardRefreshController;
use App\Http\Controllers\DatesController;
use App\Http\Controllers\DreamUniversitiesController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\MarkAlertReadController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\UpgradeDreamPlanController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('home');

Route::view('/terms', 'legal.terms')->name('terms');
Route::view('/privacy', 'legal.privacy')->name('privacy');

Route::get('/admissions', [AdmissionDashboardController::class, 'index'])->name('admissions.index');

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Dream pick stays available until the free dream university is locked.
    // After lock, dreams.unlocked sends the user to the dashboard (no going back).
    Route::middleware('dreams.unlocked')->group(function () {
        Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding');
        Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    });

    Route::middleware('dreams.locked')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('dashboard/refresh', DashboardRefreshController::class)->name('dashboard.refresh');
        Route::post('alerts/{event}/read', MarkAlertReadController::class)->name('alerts.read');
        Route::get('dates', DatesController::class)->name('dates');
        Route::get('announcements', AnnouncementsController::class)->name('announcements');
        Route::get('help', HelpCenterController::class)->name('help');
        Route::get('dreams', [DreamUniversitiesController::class, 'show'])->name('dreams');
        Route::put('dreams', [DreamUniversitiesController::class, 'update'])->name('dreams.update');
        Route::get('pricing', PricingController::class)->name('pricing');
        Route::post('dreams/upgrade', UpgradeDreamPlanController::class)->name('dreams.upgrade');
        Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
        Route::put('account', [AccountController::class, 'update'])->name('account.update');
    });
});
