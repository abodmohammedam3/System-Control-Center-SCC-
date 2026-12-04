<?php

namespace Tests\Unit\Billing;

use App\Modules\Billing\Services\MoneyMath;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * الحساب المالي الدقيق (خطة التنفيذ §4.6: DECIMAL ولا float، تقريب half-up
 * على مستوى البند قبل الجمع — ADR-020). حالات اختبار مستعارة من فخاخ الأعداد
 * العشرية المعروفة في float (0.1+0.2، 1.005، 2.675).
 */
final class MoneyMathTest extends TestCase
{
    #[Test]
    public function rounds_half_up_like_decimal_not_float(): void
    {
        $this->assertSame('0.01', MoneyMath::roundHalfUp('0.005'));
        // float(1.005) = 1.00499999... يقرّب لأسفل — bcmath يعطي الصحيح
        $this->assertSame('1.01', MoneyMath::roundHalfUp('1.005'));
        $this->assertSame('2.68', MoneyMath::roundHalfUp('2.675'));
        $this->assertSame('10.00', MoneyMath::roundHalfUp('10'));
        $this->assertSame('0.00', MoneyMath::roundHalfUp('0'));
    }

    #[Test]
    public function multiply_rounds_half_up_at_two_decimals(): void
    {
        $this->assertSame('49.98', MoneyMath::multiply('2.5', '19.99')); // 49.975 → 49.98
        $this->assertSame('0.00', MoneyMath::multiply('0', '100'));
        $this->assertSame('9999999999.99', MoneyMath::multiply('1', '9999999999.99'));
    }

    #[Test]
    public function add_and_subtract_keep_two_decimals(): void
    {
        // فخ الكلاسيكية: float(0.1+0.2) = 0.30000000000000004
        $this->assertSame('0.30', MoneyMath::add('0.1', '0.2'));
        $this->assertSame('5.00', MoneyMath::subtract('7.25', '2.25'));
        $this->assertSame('0.00', MoneyMath::subtract('1.00', '1'));
    }

    #[Test]
    public function sum_is_precise_across_many_values(): void
    {
        $this->assertSame('1.00', MoneyMath::sum(['0.1', '0.2', '0.7']));
        $this->assertSame('3.33', MoneyMath::sum(['1.11', '1.11', '1.11']));
        $this->assertSame('0.00', MoneyMath::sum([]));
    }

    #[Test]
    public function compare_uses_decimal_scale(): void
    {
        $this->assertSame(1, MoneyMath::compare('0.01', '0'));
        $this->assertSame(0, MoneyMath::compare('5', '5.00'));
        $this->assertSame(-1, MoneyMath::compare('0', '0.01'));
    }

    #[Test]
    public function negative_values_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MoneyMath::roundHalfUp('-1.50');
    }

    #[Test]
    public function invalid_values_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MoneyMath::normalize('abc');
    }

    #[Test]
    public function line_computes_gross_net_tax_and_total(): void
    {
        // 2 × 100 − 10 خصم = 190 صافي؛ ضريبة 15% = 28.50؛ الإجمالي 218.50
        $line = MoneyMath::line('2', '100', '10', '15');

        $this->assertSame('200.00', $line['gross']);
        $this->assertSame('190.00', $line['net']);
        $this->assertSame('28.50', $line['tax']);
        $this->assertSame('218.50', $line['total']);
    }

    #[Test]
    public function line_tax_is_rounded_half_up_per_line(): void
    {
        // صافي 33.33 × 15% = 4.9995 → 5.00 (تقريب على البند قبل الجمع)
        $line = MoneyMath::line('1', '33.33', '0', '15');

        $this->assertSame('5.00', $line['tax']);
        $this->assertSame('38.33', $line['total']);
    }

    #[Test]
    public function line_discount_cannot_exceed_gross(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MoneyMath::line('1', '10', '11', '0');
    }

    #[Test]
    public function line_tax_rate_bounds_enforced(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MoneyMath::line('1', '10', '0', '100.01');
    }
}
