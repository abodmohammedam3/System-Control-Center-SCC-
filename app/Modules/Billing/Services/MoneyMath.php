<?php

namespace App\Modules\Billing\Services;

use InvalidArgumentException;

/**
 * حساب مالي دقيق بلا float — خطة التنفيذ §4.6 «استخدم DECIMAL ولا float».
 * كل القيم تُعامل كسلاسل عشرية عبر bcmath بدقة 2، والتقريب half-up على
 * مستوى البند قبل الجمع (قرار محسوم في ADR-020 — لا تقريب تراكمي).
 * جميع المدخلات غير سالبة (الخصم ≤ إجمالي السطر مفروض في الخدمة).
 */
final class MoneyMath
{
    public const SCALE = 2;

    /**
     * تقريب half-up إلى خانتين عشريتين (0.005 → 0.01، 1.005 → 1.01).
     * bcmath يقص افتراضياً؛ هذا التطبيق يضيف نصف وحدة الأخيرة ثم يقص.
     */
    public static function roundHalfUp(string $value, int $scale = self::SCALE): string
    {
        // تحقق التنسيق دون تقصير مسبق — normalize يقص إلى خانتين ويهدم التقريب
        $trimmed = trim($value);

        if ($trimmed === '' || ! preg_match('/^-?\d+(\.\d+)?$/', $trimmed)) {
            throw new InvalidArgumentException("قيمة مالية غير صالحة: {$value}");
        }

        if (str_starts_with($trimmed, '-')) {
            throw new InvalidArgumentException('MoneyMath يقبل القيم غير السالبة فقط.');
        }

        // إزاحة بالعشرات، إضافة نصف وحدة، ثم قص الكسر بـ bcdiv (bcmod بمقياس 0 يقصّ الباقي نفسه)
        $factor = bcpow('10', (string) $scale, 0);
        $shifted = bcmul($trimmed, $factor, 6);
        $biased = bcadd($shifted, '0.5', 6);
        $truncated = bcdiv($biased, '1', 0);

        return self::normalize(bcdiv($truncated, $factor, $scale));
    }

    /** حاصل الضرب مقرباً half-up إلى خانتين. */
    public static function multiply(string $a, string $b, int $scale = self::SCALE): string
    {
        return self::roundHalfUp(bcmul(self::normalize($a), self::normalize($b), 6), $scale);
    }

    public static function add(string $a, string $b, int $scale = self::SCALE): string
    {
        return self::normalize(bcadd(self::normalize($a), self::normalize($b), $scale));
    }

    public static function subtract(string $a, string $b, int $scale = self::SCALE): string
    {
        return self::normalize(bcsub(self::normalize($a), self::normalize($b), $scale));
    }

    /** مجموع قائمة قيم بلا فقد دقة. */
    public static function sum(array $values, int $scale = self::SCALE): string
    {
        $total = '0';

        foreach ($values as $value) {
            $total = bcadd($total, self::normalize((string) $value), $scale);
        }

        return self::normalize($total);
    }

    /** -1، 0، 1 بحسب مقارنة قيمتين عشريتين. */
    public static function compare(string $a, string $b): int
    {
        return (int) bccomp(self::normalize($a), self::normalize($b), self::SCALE);
    }

    /** صياغة القيمة بقص الأصفار الزائدة والحفاظ على خانتين. */
    public static function normalize(string $value): string
    {
        $trimmed = trim($value);

        if ($trimmed === '' || ! preg_match('/^-?\d+(\.\d+)?$/', $trimmed)) {
            throw new InvalidArgumentException("قيمة مالية غير صالحة: {$value}");
        }

        return bcadd($trimmed, '0', self::SCALE);
    }

    /**
     * حساب بند الفاتورة كاملاً من مدخلاته (خطة التنفيذ §4.6):
     * gross = round(qty × price)؛ net = gross − discount (≥ 0)؛
     * tax = round(net × rate / 100)؛ total = net + tax.
     *
     * @return array{gross: string, net: string, tax: string, total: string}
     */
    public static function line(string $quantity, string $unitPrice, string $discount, string $taxRate): array
    {
        $gross = self::multiply($quantity, $unitPrice);
        $discount = self::normalize($discount);
        $taxRate = self::normalize($taxRate);

        if (self::compare($discount, $gross) === 1) {
            throw new InvalidArgumentException('الخصم يتجاوز إجمالي السطر.');
        }

        if (bccomp($taxRate, '0', 2) === -1 || bccomp($taxRate, '100', 2) === 1) {
            throw new InvalidArgumentException('نسبة الضريبة خارج المدى 0–100.');
        }

        $net = self::subtract($gross, $discount);
        $tax = self::multiply($net, bcdiv($taxRate, '100', 6));

        return [
            'gross' => $gross,
            'net' => $net,
            'tax' => $tax,
            'total' => self::add($net, $tax),
        ];
    }
}
