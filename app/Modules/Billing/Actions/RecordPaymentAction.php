<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\FinancialEventLogger;
use App\Modules\Billing\Services\MoneyMath;
use App\Modules\Customers\Models\Customer;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تسجيل دفعة (قبض) على مستوى العميل — خطة التنفيذ §4.6-3.
 * الابتدائي pending؛ التأكيد/الرفض عمليات منفصلة. منع تكرار الدفع بمرجع
 * خارجي فريد (خطة التنفيذ §4.6-4)، والرفض يُسجل خارج معاملة العملية (ADR-019-10).
 */
final class RecordPaymentAction
{
    public function __invoke(
        ?User $actor,
        Customer $customer,
        string $amount,
        ?string $currency = null,
        string $method = 'bank_transfer',
        ?string $externalRef = null,
        ?Carbon $paidAt = null,
        ?string $notes = null,
    ): Payment {
        $normalizedAmount = MoneyMath::normalize($amount);

        if (MoneyMath::compare($normalizedAmount, '0') !== 1) {
            throw ValidationException::withMessages([
                'amount' => __('billing.payment_amount_positive'),
            ]);
        }

        $currency = strtoupper((string) ($currency ?? SettingsRepository::get('billing_default_currency', 'SAR')));

        if ($externalRef !== null && Payment::withTrashed()->where('external_ref', $externalRef)->exists()) {
            FinancialEventLogger::log('payment', '', 'payment_status_rejected', $actor, [
                'operation' => 'record',
                'external_ref' => $externalRef,
                'customer_id' => $customer->id,
                'reason' => 'مرجع الدفع مكرر — منع تكرار الدفع (خطة التنفيذ §4.6-4)',
            ]);

            AuditLogger::log('billing.payments.status_rejected', Payment::class, null, null, [
                'operation' => 'record',
                'external_ref' => $externalRef,
            ], ['customer' => $customer->name], request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'external_ref' => __('billing.payment_ref_duplicate'),
            ]);
        }

        return DB::transaction(function () use ($actor, $customer, $normalizedAmount, $currency, $method, $externalRef, $paidAt, $notes): Payment {
            $payment = Payment::query()->forceCreate([
                'customer_id' => $customer->id,
                'status' => 'pending',
                'amount' => $normalizedAmount,
                'currency' => $currency,
                'method' => $method,
                'external_ref' => $externalRef,
                'paid_at' => $paidAt?->copy()->utc() ?? now()->utc(),
                'recorded_by' => $actor?->getAuthIdentifier(),
                'notes' => $notes,
            ]);

            FinancialEventLogger::log('payment', (string) $payment->id, 'payment_recorded', $actor, [
                'amount' => $normalizedAmount,
                'currency' => $currency,
                'method' => $method,
                'external_ref' => $externalRef,
            ]);

            AuditLogger::log('billing.payments.recorded', Payment::class, (string) $payment->id, null, [
                'amount' => $normalizedAmount,
                'currency' => $currency,
                'method' => $method,
            ], ['customer' => $customer->name], request()?->ip(), request()?->userAgent(), null, $actor);

            return $payment;
        });
    }
}
