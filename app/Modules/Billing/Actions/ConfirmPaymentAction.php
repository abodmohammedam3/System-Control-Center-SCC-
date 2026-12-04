<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\FinancialEventLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تأكيد دفعة: pending → confirmed (آلة الحالة §7). الدفعة المؤكدة وحدها
 * قابلة للتوزيع على الفواتير، ولا تُحذف بعدها — العكس عبر ReversePaymentAction.
 */
final class ConfirmPaymentAction
{
    public function __invoke(?User $actor, Payment $payment): Payment
    {
        $from = $payment->status;

        if (! in_array('confirmed', Payment::TRANSITIONS[$from] ?? [], true)) {
            FinancialEventLogger::log('payment', (string) $payment->id, 'payment_status_rejected', $actor, [
                'operation' => 'confirm',
                'from' => $from,
                'reason' => 'انتقال غير مسجل في آلة الحالة',
            ]);

            AuditLogger::log('billing.payments.status_rejected', Payment::class, (string) $payment->id, null, [
                'operation' => 'confirm',
                'from' => $from,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'status' => __('billing.status_transition_rejected', ['from' => $from, 'to' => 'confirmed']),
            ]);
        }

        return DB::transaction(function () use ($actor, $payment, $from): Payment {
            $payment->forceFill([
                'status' => 'confirmed',
                'confirmed_at' => now(),
                'confirmed_by' => $actor?->getAuthIdentifier(),
            ])->save();

            FinancialEventLogger::log('payment', (string) $payment->id, 'payment_confirmed', $actor, [
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'from' => $from,
            ]);

            AuditLogger::log('billing.payments.confirmed', Payment::class, (string) $payment->id, ['status' => $from], ['status' => 'confirmed'], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $payment;
        });
    }
}
