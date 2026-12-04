<?php

use App\Connector\Http\Controllers\CommandsController;
use App\Connector\Http\Controllers\HandshakeController;
use App\Connector\Http\Controllers\HeartbeatController;
use App\Connector\Http\Controllers\LicenseController;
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

        Route::get('/commands', [CommandsController::class, 'index'])->name('connector.commands.index');

        Route::post('/commands/{commandId}/result', [CommandsController::class, 'result'])
            ->middleware('connector.idempotency')
            ->where('commandId', '[A-Za-z0-9]{10,40}')
            ->name('connector.commands.result');
    });
