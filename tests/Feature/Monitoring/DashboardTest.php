<?php

namespace Tests\Feature\Monitoring;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Monitoring\Actions\BuildDashboardMetricsAction;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * لوحة التحكم — المرحلة M10 (خطة التنفيذ §8-M10، مواصفات البناء §Dashboard):
 * «الأرقام تطابق البيانات الفعلية» — كل رقم من استعلام فعلي، و«Cache قصير
 * (60 ثانية)»، و«لا N+1 واضح» — عدد الاستعلامات لا يتضخم مع حجم البيانات.
 * كل التجهيزات مربوطة صراحة بالتثبيتات حتى تبقى أعداد العملاء مضبوطة.
 */
final class DashboardTest extends TestCase
{
    public function test_numbers_match_actual_data(): void
    {
        $customerActive1 = Customer::factory()->create(['status' => 'active']);
        $customerActive2 = Customer::factory()->create(['status' => 'active']);
        Customer::factory()->create(['status' => 'archived']);

        $online1 = Installation::factory()->active()->create(['customer_id' => $customerActive1->id]);
        $online2 = Installation::factory()->active()->create(['customer_id' => $customerActive2->id]);
        $offline = Installation::factory()->active()->create(['customer_id' => $customerActive1->id]);
        Installation::factory()->active()->create(['customer_id' => $customerActive2->id]);

        $online1->forceFill(['connection_status' => 'online', 'last_heartbeat_at' => now()])->save();
        $online2->forceFill(['connection_status' => 'online', 'last_heartbeat_at' => now()])->save();
        $offline->forceFill(['connection_status' => 'offline', 'last_heartbeat_at' => now()->subMinutes(30)])->save();

        License::factory()->expiringIn(10)->create(['installation_id' => $online1->id]);
        License::factory()->expired()->create(['installation_id' => $online2->id]);
        License::factory()->create([
            'installation_id' => $offline->id,
            'status' => 'active',
            'ends_at' => now()->addYear(),
        ]);

        Subscription::factory()->endingIn(10)->create(['installation_id' => $online1->id]);
        Subscription::factory()->expired()->create(['installation_id' => $online2->id]);

        SupportSession::factory()->active()->create(['installation_id' => $online1->id]);
        SupportSession::factory()->active()->create(['installation_id' => $online2->id]);
        SupportSession::factory()->awaitingApproval()->create(['installation_id' => $offline->id]);

        Alert::query()->create([
            'type' => Alert::TYPE_LICENSE_EXPIRED,
            'severity' => Alert::SEVERITY_CRITICAL,
            'title' => 'انتهاء ترخيص',
            'body' => 'نص',
        ]);
        Alert::query()->create([
            'type' => Alert::TYPE_OFFLINE_DETECTED,
            'severity' => Alert::SEVERITY_WARNING,
            'title' => 'انقطاع',
            'body' => 'نص',
            'acknowledged_at' => now(),
        ]);

        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'testing.action',
        ]);

        $metrics = app(BuildDashboardMetricsAction::class)();

        // العملاء: 3 إجمالاً — 2 نشط و1 مؤرشف (كل التجهيزات مربوطة أعلاه)
        $this->assertSame(3, $metrics['customers']['total']);
        $this->assertSame(2, $metrics['customers']['active']);
        $this->assertSame(1, $metrics['customers']['archived']);

        // التثبيتات وOnline/Offline
        $this->assertSame(4, $metrics['installations']['total']);
        $this->assertSame(2, $metrics['installations']['online']);
        $this->assertSame(1, $metrics['installations']['offline']);
        $this->assertSame(1, $metrics['installations']['never_connected']);
        $this->assertSame(4, $metrics['installations']['by_status']['active']);

        // التراخيص: نافذة 30 يوماً — واحد ينتهي خلالها وواحد منتهٍ
        $this->assertSame(1, $metrics['licenses']['expiring_in_window']);
        $this->assertSame(1, $metrics['licenses']['expired']);
        // نشطان: القريب من الانتهاء (ضمن النافذة) والبعيد (سنة)
        $this->assertSame(2, $metrics['licenses']['active']);

        // الاشتراكات
        $this->assertSame(1, $metrics['subscriptions']['active']);
        $this->assertSame(1, $metrics['subscriptions']['expired']);
        $this->assertSame(1, $metrics['subscriptions']['expiring_in_window']);

        // جلسات الدعم
        $this->assertSame(2, $metrics['support']['active']);
        $this->assertSame(1, $metrics['support']['awaiting_approval']);

        // التنبيهات: المقروء لا يُحتسب
        $this->assertSame(1, $metrics['alerts']['unread']);
        $this->assertSame(1, $metrics['alerts']['critical_unread']);

        // آخر Audit — يتصدر لأن occurred_at يليه أحدث صف (الـ Seed قد يكتب أحداثاً سابقة)
        $this->assertSame(1, $metrics['lists']['recent_audit']->where('action', 'testing.action')->count());
        $this->assertSame('testing.action', $metrics['lists']['recent_audit']->first()->action);

        // قوائم قرب الانتهاء
        $this->assertSame(1, $metrics['lists']['expiring_licenses']->count());
        $this->assertSame(1, $metrics['lists']['expiring_subscriptions']->count());
        $this->assertSame(2, $metrics['lists']['active_sessions']->count());

        // العرض الفعلي يجمع الأسماء ويظهر بيانات القوائم
        $admin = $this->confirmedAdmin('dash@test.local');
        $this->asUser($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee($online1->name);
    }

    public function test_dashboard_uses_short_cache(): void
    {
        Customer::factory()->create(['status' => 'active']);

        $metrics1 = app(BuildDashboardMetricsAction::class)();
        $this->assertSame(1, $metrics1['customers']['total']);

        // بيانات جديدة لا تظهر فوراً — Cache قصير 60 ثانية (مواصفات البناء §Dashboard)
        Customer::factory()->create(['status' => 'active']);

        $metrics2 = app(BuildDashboardMetricsAction::class)();
        $this->assertSame(1, $metrics2['customers']['total']);

        // بعد التخلص من الـ Cache تُحسب من البيانات الفعلية مجدداً
        Cache::forget(BuildDashboardMetricsAction::CACHE_KEY);
        $metrics3 = app(BuildDashboardMetricsAction::class)();
        $this->assertSame(2, $metrics3['customers']['total']);
    }

    public function test_no_n_plus_one_query_growth(): void
    {
        // تشغيل أول: صفان في كل قائمة — Eager Loading بحمولة ثابتة لكل علاقة
        $customer = Customer::factory()->create();

        $installations = Installation::factory()->active()->count(2)->create(['customer_id' => $customer->id]);
        foreach ($installations as $installation) {
            License::factory()->expiringIn(10)->create(['installation_id' => $installation->id]);
            Subscription::factory()->endingIn(10)->create(['installation_id' => $installation->id]);
            SupportSession::factory()->active()->create(['installation_id' => $installation->id]);
            Alert::query()->create([
                'type' => Alert::TYPE_OFFLINE_DETECTED,
                'severity' => Alert::SEVERITY_WARNING,
                'title' => 'انقطاع',
                'body' => 'نص',
                'installation_id' => $installation->id,
            ]);
        }

        Cache::forget(BuildDashboardMetricsAction::CACHE_KEY);
        // تدفئة Cache الإعدادات خارج القياس — لا فرق حرارة بين التشغيلين
        SettingsRepository::all();

        Cache::forget(BuildDashboardMetricsAction::CACHE_KEY);
        DB::enableQueryLog();
        app(BuildDashboardMetricsAction::class)();
        $queriesBaseline = count(DB::getQueryLog());
        DB::flushQueryLog();
        DB::disableQueryLog();

        // تشغيل ثانٍ: 10 صفوف في كل قائمة (الحد الأقصى للقوائم) — عدد الاستعلامات ثابت
        Installation::factory()->active()->count(8)->create(['customer_id' => $customer->id]);
        foreach (Installation::query()->get() as $installation) {
            License::factory()->expiringIn(10)->create(['installation_id' => $installation->id]);
            Subscription::factory()->endingIn(10)->create(['installation_id' => $installation->id]);
            SupportSession::factory()->active()->create(['installation_id' => $installation->id]);
            Alert::query()->create([
                'type' => Alert::TYPE_OFFLINE_DETECTED,
                'severity' => Alert::SEVERITY_WARNING,
                'title' => 'انقطاع',
                'body' => 'نص',
                'installation_id' => $installation->id,
            ]);
        }

        Cache::forget(BuildDashboardMetricsAction::CACHE_KEY);
        DB::enableQueryLog();
        app(BuildDashboardMetricsAction::class)();
        $queriesAfter = count(DB::getQueryLog());
        DB::disableQueryLog();

        // القبول: لا N+1 واضح — عدد الاستعلامات لا يتضخم مع حجم البيانات
        $this->assertSame($queriesBaseline, $queriesAfter);
    }

    public function test_window_setting_controls_expiry_card(): void
    {
        $installation = Installation::factory()->active()->create();

        License::factory()->expiringIn(40)->create(['installation_id' => $installation->id]);

        $metrics = app(BuildDashboardMetricsAction::class)();
        $this->assertSame(0, $metrics['licenses']['expiring_in_window']);

        // النافذة قابلة للضبط من الإعدادات (مواصفات البناء §Dashboard: قابلة للضبط)
        SettingsRepository::set('dashboard_expiry_window_days', 45);
        Cache::forget(BuildDashboardMetricsAction::CACHE_KEY);

        $metrics = app(BuildDashboardMetricsAction::class)();
        $this->assertSame(1, $metrics['licenses']['expiring_in_window']);
        $this->assertSame(45, $metrics['window_days']);
    }

    public function test_dashboard_blocks_gated_by_permissions(): void
    {
        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'testing.gated_action',
        ]);

        // مستخدم بلا صلاحيات: يرى اللوحة، ولا يرى أحداث Audit (§0.1-7 فرض خادمي)
        $plain = $this->plainUser('gated@test.local');
        $this->asUser($plain)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('testing.gated_action');

        // المدير يرى الأحداث
        $admin = $this->confirmedAdmin('gate-admin@test.local');
        $this->asUser($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('testing.gated_action');
    }
}
