<?php

use App\Connector\Http\Middleware\ConnectorIdempotency;
use App\Connector\Http\Middleware\VerifyConnectorSignature;
use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Connector\Support\Envelope;
use App\Modules\IAM\Http\Middleware\EnsurePermission;
use App\Modules\IAM\Http\Middleware\EnsureTwoFactorSession;
use App\Modules\IAM\Http\Middleware\EnsureUserIsActive;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            // قناة Connector API — منفصلة تماماً عن قناة الإدارة (خطة التنفيذ §3.3/§4.9)
            RouteFacade::middleware(['connector.auth'])->group(__DIR__.'/../routes/connector.php');
        },
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'user.active' => EnsureUserIsActive::class,
            'iam.session' => EnsureTwoFactorSession::class,
            'permission' => EnsurePermission::class,
            // وسائط قناة Connector (M6 — خطة التنفيذ §4.8)
            'connector.auth' => VerifyConnectorSignature::class,
            'connector.idempotency' => ConnectorIdempotency::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // استجابات قناة Connector حصراً بالغلاف الموحد (خطة التنفيذ §4.9)
        $exceptions->render(function (ConnectorException $e, Request $request) {
            return $e->render();
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/connector/*')) {
                return null;
            }

            return Envelope::fail(ConnectorError::ValidationError, __('connector.validation_failed'), [
                'fields' => $e->errors(),
            ]);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/connector/*')) {
                return null;
            }

            return Envelope::fail(ConnectorError::NotFound, __('connector.not_found'));
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/connector/*')) {
                return null;
            }

            report($e);

            return Envelope::fail(ConnectorError::InternalError, __('connector.internal_error'));
        });
    })->create();
