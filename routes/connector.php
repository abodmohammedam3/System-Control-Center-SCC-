<?php

use App\Connector\Http\Controllers\CommandsController;
use App\Connector\Http\Controllers\DevicesController;
use App\Connector\Http\Controllers\HandshakeController;
use App\Connector\Http\Controllers\HeartbeatController;
use App\Connector\Http\Controllers\LicenseController;
use App\Connector\Http\Controllers\SupportSessionsController;
use App\Connector\Http\Controllers\UpdatesController;
use Illuminate\Support\Facades\Route;

/**
 * قناة Connector API — إصدار v1 (خطة التنفيذ §4.9):
 * منفصلة تماماً عن قناة الإدارة (Guards وMiddleware مختلفة — §3.3).
 * المصادقة HMAC عبر وسيط connector.auth؛ Idempotency على العمليات المغيرة للحالة.
 */
Route::prefix('api/connector/v1')
    ->middleware(['connector.auth'])
    ->group(function (): void {
        Route::post('/handshake', HandshakeController::class)
            ->middleware('connector.idempotency')
            ->name('connector.handshake');

        Route::post('/heartbeat', HeartbeatController::class)
            ->middleware('connector.idempotency')
            ->name('connector.heartbeat');

        Route::get('/license', LicenseController::class)->name('connector.license');

        // نقاط الأجهزة — M7 (خطة التنفيذ §4.11/§8-M7): register وunregister
        // مغيرا للحالة فخلف Idempotency؛ check قرار قراءة فوراً بلا مفتاح
        Route::post('/devices/register', [DevicesController::class, 'register'])
            ->middleware('connector.idempotency')
            ->name('connector.devices.register');

        Route::post('/devices/check', [DevicesController::class, 'check'])
            ->name('connector.devices.check');

        Route::post('/devices/unregister', [DevicesController::class, 'unregister'])
            ->middleware('connector.idempotency')
            ->name('connector.devices.unregister');

        Route::get('/commands', [CommandsController::class, 'index'])->name('connector.commands.index');

        Route::post('/commands/{commandId}/result', [CommandsController::class, 'result'])
            ->middleware('connector.idempotency')
            ->where('commandId', '[A-Za-z0-9]{10,40}')
            ->name('connector.commands.result');

        // جلسات الدعم — M8 (مواصفات البناء §7.3): حالة الجلسة وصلاحياتها وهوية
        // الموظف (FR-SUP-008)، وتسجيل أحداث الجلسة مع فرض الـ Scopes خادمياً.
        Route::get('/support/session/{sessionId}', [SupportSessionsController::class, 'show'])
            ->where('sessionId', '[A-Za-z0-9]{10,40}')
            ->name('connector.support.show');

        Route::post('/support/session/{sessionId}/events', [SupportSessionsController::class, 'events'])
            ->middleware('connector.idempotency')
            ->where('sessionId', '[A-Za-z0-9]{10,40}')
            ->name('connector.support.events');

        // تقارير التحديث — M9 (خطة التنفيذ §4.9/§8-M9): بدء/نجاح/فشل مع فرض
        // «لا تثبيت صامت» خادمياً — أي بدء دون موافقة عميل معتمدة يرفض UPDATE_NOT_APPROVED.
        Route::post('/updates/report', [UpdatesController::class, 'store'])
            ->middleware('connector.idempotency')
            ->name('connector.updates.report');
    });
