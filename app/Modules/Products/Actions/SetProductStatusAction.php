<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * تغيير حالة المنتج عبر آلة الحالة فقط (خطة التنفيذ §7):
 * draft → active/retired، active → retired، retired نهائي.
 * أي انتقال غير مسجل يُرفض خادميًا والسبب إلزامي والانتقال يُسجَّل في Audit.
 */
final class SetProductStatusAction
{
    public function __invoke(User $actor, Product $product, string $status, string $reason): Product
    {
        if (! in_array($status, Product::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => __('products.invalid_status'),
            ]);
        }

        $old = $product->status;

        if (! in_array($status, Product::TRANSITIONS[$old], true)) {
            AuditLogger::log('products.status_rejected', Product::class, (string) $product->id, [
                'status' => $old,
            ], [
                'attempted' => $status,
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent());

            throw ValidationException::withMessages([
                'status' => __('products.invalid_transition', ['from' => $old, 'to' => $status]),
            ]);
        }

        $product->forceFill(['status' => $status])->save();

        AuditLogger::log('products.status_changed', Product::class, (string) $product->id, [
            'status' => $old,
        ], [
            'status' => $status,
        ], [
            'reason' => $reason,
        ], request()?->ip(), request()?->userAgent());

        return $product;
    }
}
