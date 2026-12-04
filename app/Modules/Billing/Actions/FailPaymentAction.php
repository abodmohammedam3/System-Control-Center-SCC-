<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\FinancialEventLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * رفض دفعة معلقة: pending → failed بسبب إلزامي (آلة الحالة §7).
 * failed نهائي — الدفع البديل يُسجل كدفعة جديدة.
 */
final class FailPaymentAction
{
    public function __invoke(?User $actor, Payment $payment, string $reason): Payment
    {
        $from = $payment->status;

        if (! in_array('failed', Payment::TRANSITIONS[$from] ?? [], true)) {
            FinancialEventLogger::log('payment', (string) $payment->id, 'payment_status_rejected', $actor, [
                'operation' => 'fail',
                'from' => $from,
                'reason' => 'انتقال غير مسجل في آلة الحالة',
            ]);

            AuditLogger::log('billing.payments.status_rejected', Payment::class, (string) $payment->id, null, [
                'operation' => 'fail',
                'from' => $from,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'status' => __('billing.status_transition_rejected', ['from' => $from, 'to' => 'failed']),
            ]);
        }

        return DB::transaction(function () use ($actor, $payment, $from, $reason): Payment {
            $payment->forceFill([
                'status' => 'failed',
                'failed_at' => now(),
                'fail_reason' => $reason,
            ])->save();

            FinancialEventLogger::log('payment', (string) $payment->id, 'payment_failed', $actor, [
                'from' => $from,
                'reason' => $reason,
            ]);

            AuditLogger::log('billing.payments.failed', Payment::class, (string) $payment->id, ['status' => $from], ['status' => 'failed', 'reason' => $reason], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $payment;
        });
    }
}
