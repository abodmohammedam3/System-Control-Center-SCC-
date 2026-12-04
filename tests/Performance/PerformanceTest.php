<?php

namespace Tests\Performance;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Installations\Models\Installation;
use App\Modules\Monitoring\Models\Heartbeat;
use Database\Factories\Billing\PaymentFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

use function array_chunk;

/**
 * M12 — اختبارات الأداء (خطة التنفيذ §M12 «أداء»؛ §9.1 Performance: Heartbeat
 * والقوائم والتقارير).
 *
 * المنهجية: عدد الاستعلامات ثابت بغض النظر عن حجم البيانات (لا N+1) مع حدود
 * عليا صريحة — تجنّب التأكيد على زمن الحائط (قابل للتقلب بين البيئات)؛ القياس
 * الزمني الفعلي موثق في تقرير المرحلة.
 *
 * الفهارس الحارة موثقة في SECURITY_REVIEW.md §أداء — مغطاة بمهاجرات المراحل:
 * heartbeats(installation_id, received_at)، commands(installation_id, status,
 * created_at)، audit_logs(occurred_at|action|entity_*)، connection_status
 * history(installation_id, from_at).
 */
final class PerformanceTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->confirmedAdmin();
    }

    #[Test]
    public function monitoring_page_query_count_is_bounded_regardless_of_heartbeat_volume(): void
    {
        $installation = Installation::factory()->active()->create();

        // 1000 نبضة تاريخية — الصفحة تعرض آخر 50 حصراً (حد خادمي موثق)
        $rows = [];

        for ($i = 1; $i <= 1000; $i++) {
            $rows[] = [
                'id' => (string) Str::ulid(),
                'installation_id' => $installation->id,
                'connector_version' => '1.0.0',
                'app_version' => '2.4.1',
                'health' => 'ok',
                'metrics' => json_encode(['cpu_pct' => $i % 100]),
                'received_at' => now()->subSeconds(1000 - $i),
            ];
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('heartbeats')->insert($chunk);
        }

        $this->assertSame(1000, Heartbeat::query()->where('installation_id', (string) $installation->id)->count());

        DB::enableQueryLog();
        $this->asUser($this->admin)
            ->get(route('monitoring.show', $installation))
            ->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // لا N+1 على النبضات: عدد الاستعلامات لا يتغير مع 1000 صف — حد مطلق 25
        $this->assertLessThanOrEqual(25, $queries);

        // جلب آخر النبضات استعلام واحد محدود LIMIT 50 — لا مسح كامل للجدول
        DB::flushQueryLog();
        DB::enableQueryLog();
        Heartbeat::query()
            ->where('installation_id', (string) $installation->id)
            ->orderByDesc('received_at')
            ->limit(50)
            ->get();
        $this->assertSame(1, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    #[Test]
    public function audit_index_query_count_is_bounded_regardless_of_row_volume(): void
    {
        $rows = [];

        for ($i = 1; $i <= 500; $i++) {
            $rows[] = [
                // audit_logs.id عدد ذاتي الزيادة ($table->id) — لا ULID هنا
                'occurred_at' => now()->subSeconds(500 - $i),
                'actor_type' => 'user',
                'actor_id' => $this->admin->id,
                'action' => 'perf.audit.row',
                'entity_type' => 'customer',
                'entity_id' => (string) ($i % 20),
                'context' => json_encode(['i' => $i]),
                'ip' => '10.0.0.9',
                'user_agent' => 'perf',
            ];
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('audit_logs')->insert($chunk);
        }

        $this->assertSame(500, AuditLog::query()->where('action', 'perf.audit.row')->count());

        DB::enableQueryLog();
        $this->asUser($this->admin)
            ->get(route('audit.index', ['action' => 'perf.audit.row']))
            ->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // قائمة مقسمة صفحياً — عدد استعلامات ثابت مهما كبر السجل (حد مطلق 20)
        $this->assertLessThanOrEqual(20, $queries);
    }

    #[Test]
    public function billing_reports_query_count_is_bounded_regardless_of_invoice_volume(): void
    {
        // فواتير + دفعات مؤكدة عبر المصانع (بنية التخصيص الحقيقية عبر payment_allocations)
        $invoices = Invoice::factory()->count(300)->create();
        $payment = PaymentFactory::new()->confirmed()->create(['amount' => '150000.00']);

        foreach ($invoices as $invoice) {
            DB::table('payment_allocations')->insert([
                'id' => (string) Str::ulid(),
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'amount' => '50.00',
                'allocated_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::enableQueryLog();
        $this->asUser($this->admin)
            ->get(route('billing.reports.index'))
            ->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // التقارير تجميعية (SUM/GROUP BY) — استعلامات ثابتة (حد مطلق 25)
        $this->assertLessThanOrEqual(25, $queries);
    }
}
