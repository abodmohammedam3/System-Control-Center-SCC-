<?php

namespace Tests\Feature\Billing;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\MoneyMath;
use App\Modules\Customers\Models\Customer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M5 — تقارير التحصيل والإيرادات (خطة التنفيذ §8-M5):
 * الإجماليات لكل عملة (بلا تحويل)، المستحقات مشتقة (استحقاق + رصيد موجب)،
 * المسودات والملغاة بلا أثر، Deny-by-default.
 */
final class BillingReportsTest extends TestCase
{
    private function buildFixtures(): Customer
    {
        $customer = Customer::factory()->create(['status' => 'active']);

        // صادرة غير مسددة
        Invoice::factory()->issued()->priced('1000.00')->create(['customer_id' => $customer->id]);
        // مسددة جزئياً 300
        Invoice::factory()->partiallyPaid('300.00')->priced('1200.00')->create(['customer_id' => $customer->id]);
        // مسددة كاملة (priced قبل paid حتى يقرأ paid_amount الإجمالي الصحيح)
        Invoice::factory()->priced('500.00')->paid()->create(['customer_id' => $customer->id]);
        // متأخرة: استحقاق فات + رصيد كامل
        Invoice::factory()->overdue()->priced('700.00')->create(['customer_id' => $customer->id]);
        // مسودة — بلا أثر مالي
        Invoice::factory()->draft()->priced('999.00')->create(['customer_id' => $customer->id]);
        // ملغاة — بلا أثر مالي
        Invoice::factory()->void()->priced('888.00')->create(['customer_id' => $customer->id]);
        // عملة أخرى
        Invoice::factory()->issued()->priced('200.00', 'USD')->create(['customer_id' => $customer->id]);

        return $customer;
    }

    #[Test]
    public function report_aggregates_match_actual_data(): void
    {
        $this->buildFixtures();
        $finance = $this->userWithRole('finance_officer');

        $response = $this->asUser($finance)->get(route('billing.reports.index'));
        $response->assertOk();

        $byCurrency = $response->viewData('byCurrency');

        $sar = $byCurrency->firstWhere('currency', 'SAR');
        $this->assertNotNull($sar);
        // الصادرات الفعلية: 1000 + 1200 + 500 + 700 (المسودة والملغاة خارجها)
        $this->assertSame(4, (int) $sar->invoices_count);
        $this->assertSame('3400.00', MoneyMath::normalize((string) $sar->billed));
        // المحصل: جزئي 300 + كامل 500
        $this->assertSame('800.00', MoneyMath::normalize((string) $sar->collected));
        $this->assertSame('2600.00', MoneyMath::normalize((string) $sar->outstanding));

        $usd = $byCurrency->firstWhere('currency', 'USD');
        $this->assertNotNull($usd);
        $this->assertSame('200.00', MoneyMath::normalize((string) $usd->billed));
    }

    #[Test]
    public function overdue_is_derived_not_stored(): void
    {
        $customer = $this->buildFixtures();
        $finance = $this->userWithRole('finance_officer');

        $response = $this->asUser($finance)->get(route('billing.reports.index', ['overdue' => 1]));
        $overdue = $response->viewData('overdue');

        // الفاتورة المتأخرة وحدها: مستحقة قديمة برصيد موجب
        $this->assertSame(1, $overdue->count());
        $this->assertSame('700.00', (string) $overdue->first()->balance());

        // فلتر القائمة الرئيسي يعمل أيضاً
        $list = $this->asUser($finance)->get(route('billing.invoices.index', ['overdue' => 1]));
        $list->assertOk();
        $this->assertSame(1, $list->viewData('invoices')->count());
    }

    #[Test]
    public function date_filter_limits_report_period(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);

        Invoice::factory()->issued()->priced('100.00')->create([
            'customer_id' => $customer->id,
            'issued_at' => now()->utc()->subDays(10),
        ]);
        Invoice::factory()->issued()->priced('900.00')->create([
            'customer_id' => $customer->id,
            'issued_at' => now()->utc()->subDays(1),
        ]);

        $finance = $this->userWithRole('finance_officer');
        $from = now()->utc()->subDays(5)->toDateString();

        $byCurrency = $this->asUser($finance)
            ->get(route('billing.reports.index', ['from' => $from]))
            ->viewData('byCurrency');

        $sar = $byCurrency->firstWhere('currency', 'SAR');
        $this->assertNotNull($sar);
        $this->assertSame(1, (int) $sar->invoices_count);
        $this->assertSame('900.00', MoneyMath::normalize((string) $sar->billed));
    }

    #[Test]
    public function permission_matrix_enforced_for_reports(): void
    {
        $plain = $this->plainUser();
        $this->asUser($plain)->get(route('billing.reports.index'))->assertStatus(403);

        $support = $this->userWithRole('support_agent', 'rep-support@test.local');
        $this->asUser($support)->get(route('billing.reports.index'))->assertStatus(403);

        $manager = $this->userWithRole('operations_manager', 'rep-manager@test.local');
        $this->asUser($manager)->get(route('billing.reports.index'))->assertOk();

        $auditor = $this->userWithRole('auditor', 'rep-auditor@test.local');
        $this->asUser($auditor)->get(route('billing.reports.index'))->assertOk();

        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->get(route('billing.reports.index'))->assertOk();
    }
}
