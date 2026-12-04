<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\InvoiceSequence;

/**
 * توليد رقم الفاتورة: INV-{year}-{seq} — رقم فاتورة فريد ضمن نطاقه السنوي
 * (خطة التنفيذ §4.6-2). lockForUpdate داخل معاملة المنادي يمنع التزامن في
 * MySQL؛ القيد الفريد على (scope, year) في القاعدة ضمان نهائي مستقل عن المحرك.
 */
final class InvoiceNumberService
{
    public const SCOPE = 'invoice';

    public static function next(?int $year = null): string
    {
        $year ??= (int) now()->utc()->year;

        $sequence = InvoiceSequence::query()
            ->where('scope', self::SCOPE)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($sequence === null) {
            $sequence = InvoiceSequence::query()->create([
                'scope' => self::SCOPE,
                'year' => $year,
                'next_number' => 1,
            ]);
        }

        $number = sprintf('INV-%d-%06d', $year, $sequence->next_number);

        $sequence->forceFill(['next_number' => $sequence->next_number + 1])->save();

        return $number;
    }
}
