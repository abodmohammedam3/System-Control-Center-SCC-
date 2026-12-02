<?php

use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\IAM\Http\Controllers\DashboardController;
use App\Modules\IAM\Http\Controllers\LoginController;
use App\Modules\IAM\Http\Controllers\RoleController;
use App\Modules\IAM\Http\Controllers\TwoFactorController;
use App\Modules\IAM\Http\Controllers\UserController;
use App\Modules\Settings\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? 'dashboard' : 'login'));

// مسارات الضيوف
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
});

Route::post('/login', [LoginController::class, 'store'])
    ->middleware('throttle:login')
    ->name('login.attempt');

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// مسارات 2FA داخل الجلسة (مستثناة من وسيط iam.session)
Route::middleware('auth')->group(function (): void {
    Route::get('/2fa/challenge', [TwoFactorController::class, 'challenge'])->name('2fa.challenge');
    Route::post('/2fa/verify', [TwoFactorController::class, 'verify'])->name('2fa.verify');
    Route::get('/2fa/setup', [TwoFactorController::class, 'setup'])->name('2fa.setup');
    Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])->name('2fa.confirm');
    Route::get('/2fa/codes', [TwoFactorController::class, 'codes'])->name('2fa.codes');
});

// لوحة الإدارة: جلسة نشطة + مستخدم نشط + جلسة 2FA مكتملة
Route::middleware(['auth', 'user.active', 'iam.session'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // خدمة 2FA الذاتية (إلغاء/إعادة توليد تتطلب جلسة مكتملة)
    Route::post('/2fa/disable', [TwoFactorController::class, 'disable'])->name('2fa.disable');
    Route::post('/2fa/regenerate', [TwoFactorController::class, 'regenerate'])->name('2fa.regen');

    // المستخدمون
    Route::middleware('permission:users.view')->group(function (): void {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
    });

    Route::middleware('permission:users.create')->group(function (): void {
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
    });

    Route::middleware('permission:users.update')->group(function (): void {
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    });

    Route::middleware('permission:users.disable')->group(function (): void {
        Route::patch('/users/{user}/status', [UserController::class, 'setStatus'])->name('users.status');
    });

    // الأدوار (عرض المصفوفة فقط في v1)
    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('permission:roles.view')
        ->name('roles.index');

    // سجل التدقيق — عرض/فلترة/تصدير فقط، بلا تعديل أو حذف
    Route::get('/audit', [AuditLogController::class, 'index'])
        ->middleware('permission:audit.view')
        ->name('audit.index');

    Route::get('/audit/export', [AuditLogController::class, 'export'])
        ->middleware('permission:audit.export')
        ->name('audit.export');

    // الإعدادات
    Route::get('/settings', [SettingsController::class, 'edit'])
        ->middleware('permission:settings.view')
        ->name('settings.edit');

    Route::put('/settings', [SettingsController::class, 'update'])
        ->middleware('permission:settings.manage')
        ->name('settings.update');
});
