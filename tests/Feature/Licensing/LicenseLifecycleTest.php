<?php

namespace Tests\Feature\Licensing;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Products\Models\Product;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionEvent;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M4 عبر HTTP (خطة التنفيذ §M4، مواصفات البناء §9.1/§9.2):
 * دورة الترخيص كاملة (إصدار/تفعيل/تجديد/تمديد/تعليق/استئناف/إبطال)،
 * الصلاحيات Deny-by-default، Audit لكل عملية، وRBAC المالية للاشتراكات.
 */
final class LicenseLifecycleTest extends TestCase
{
    private function activeInstallation(): Installation
    {
        return Installation::factory()->active()->create([
            'customer_id' => Customer::factory()->create(['status' => 'active'])->id,
            'product_id' => Product::factory()->create(['status' => 'active'])->id,
        ]);
    }

    private function licensePayload(): array
    {
        return [
            'starts_at' => Carbon::parse('2026-01-01T00:00:00Z')->format('Y-m-d\TH:i'),
            'ends_at' => Carbon::parse('2027-01-01T00:00:00Z')->format('Y-m-d\TH:i'),
            'grace_period_days' => 7,
            'max_devices' => 10,
            'max_users' => 50,
        ];
    }

    #[Test]
    public function operations_manager_issues_activates_and_full_lifecycle(): void
    {
        $manager = $this->userWithRole('operations_manager');
        $installation = $this->activeInstallation();

        // الإصدار → مسودة
        $this->asUser($manager)->post(route('licenses.store', $installation), $this->licensePayload())
            ->assertRedirect();

        $license = License::query()->where('installation_id', $installation->id)->firstOrFail();
        $this->assertSame('draft', $license->status);
        $this->assertSame(10, $license->limits['max_devices']);

        $audit = AuditLog::query()->where('action', 'licenses.issued')->where('entity_id', (string) $license->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame($manager->id, $audit->actor_id);

        // التفعيل → نشط + رمز موقّع
        $this->asUser($manager)->post(route('licenses.activate', $license))->assertRedirect();
        $license->refresh();
        $this->assertSame('active', $license->status);
        $this->assertNotNull($license->signed_token);
        $this->assertNotNull($license->last_issued_token_kid);

        // تجديد → فترة جديدة + version أعلى
        $oldEndsAt = $license->ends_at->copy();
        $this->asUser($manager)->post(route('licenses.renew', $license), ['duration_days' => 365, 'reason' => 'تجديد'])
            ->assertRedirect();
        $license->refresh();
        $this->assertSame(2, $license->version);
        $this->assertTrue($license->ends_at->gt($oldEndsAt));

        // تمديد
        $this->asUser($manager)->post(route('licenses.extend', $license), ['duration_days' => 30, 'reason' => 'امتداد'])
            ->assertRedirect();
        $license->refresh();
        $this->assertSame(3, $license->version);

        // تعليق بسبب إلزامي
        $this->asUser($manager)->post(route('licenses.suspend', $license), ['reason' => 'عدم السداد'])
            ->assertRedirect();
        $license->refresh();
        $this->assertSame('suspended', $license->status);

        // استئناف
        $this->asUser($manager)->post(route('licenses.resume', $license), ['reason' => 'تم السداد'])
            ->assertRedirect();
        $license->refresh();
        $this->assertSame('active', $license->status);

        // إبطال نهائي
        $this->asUser($manager)->post(route('licenses.revoke', $license), ['reason' => 'نهاية العقد'])
            ->assertRedirect();
        $license->refresh();
        $this->assertSame('revoked', $license->status);
        $this->assertNotNull($license->revoked_at);

        // سجل أحداث كامل بالترتيب
        $types = LicenseEvent::query()->where('license_id', $license->id)->orderBy('id')->pluck('type')->all();
        $this->assertSame(['issued', 'activated', 'renewed', 'extended', 'suspended', 'resumed', 'revoked'], $types);
    }

    #[Test]
    public function suspension_without_reason_is_rejected_by_validation(): void
    {
        $manager = $this->userWithRole('operations_manager');
        $license = License::factory()->active()->create();

        $this->asUser($manager)->post(route('licenses.suspend', $license), ['reason' => ''])
            ->assertSessionHasErrors('reason');
    }

    #[Test]
    public function issue_form_uses_friendly_validation_errors(): void
    {
        $manager = $this->userWithRole('operations_manager');
        $installation = $this->activeInstallation();

        $this->asUser($manager)->post(route('licenses.store', $installation), [
            'starts_at' => '2027-01-01T00:00',
            'ends_at' => '2026-01-01T00:00', // نهاية قبل البداية
        ])->assertSessionHasErrors();

        // منع المزدوج عبر HTTP: بعد إصدار مسودة، إصدار آخر يرفض
        $payload = $this->licensePayload();
        $this->asUser($manager)->post(route('licenses.store', $installation), $payload)->assertRedirect();
        $this->asUser($manager)->post(route('licenses.store', $installation), $payload)
            ->assertSessionHasErrors('installation_id');
    }

    #[Test]
    public function manager_sees_issue_and_subscription_forms(): void
    {
        $manager = $this->userWithRole('operations_manager');
        $installation = $this->activeInstallation();

        $this->asUser($manager)->get(route('licenses.create', $installation))
            ->assertOk()
            ->assertSee(__('licensing.starts_at'))
            ->assertSee(__('licensing.max_devices'));

        $this->asUser($manager)->get(route('subscriptions.create', $installation))
            ->assertOk()
            ->assertSee(__('licensing.period_start'));

        $this->asUser($manager)->get(route('licenses.index'))
            ->assertOk()
            ->assertSee(__('licensing.title'));
    }

    #[Test]
    public function support_agent_cannot_issue_or_manage_licenses(): void
    {
        // Deny by default — موظف الدعم يعرض فقط (خطة التنفيذ §9.2، مواصفات البناء §9.2)
        $agent = $this->userWithRole('support_agent');
        $installation = $this->activeInstallation();

        $this->asUser($agent)->get(route('licenses.index'))->assertOk();
        $this->asUser($agent)->get(route('licenses.create', $installation))->assertForbidden();
        $this->asUser($agent)->post(route('licenses.store', $installation), $this->licensePayload())->assertForbidden();

        $license = License::factory()->active()->create(['installation_id' => $installation->id]);
        $this->asUser($agent)->get(route('licenses.show', $license))->assertOk();
        $this->asUser($agent)->post(route('licenses.suspend', $license), ['reason' => 'محاولة'])->assertForbidden();

        $this->assertSame('active', $license->fresh()->status);
    }

    #[Test]
    public function auditor_is_read_only(): void
    {
        $auditor = $this->userWithRole('auditor');
        $license = License::factory()->active()->create();

        $this->asUser($auditor)->get(route('licenses.index'))->assertOk();
        $this->asUser($auditor)->get(route('licenses.show', $license))->assertOk();
        $this->asUser($auditor)->post(route('licenses.revoke', $license), ['reason' => 'محاولة'])->assertForbidden();
        $this->asUser($auditor)->post(route('licenses.renew', $license), ['duration_days' => 30])->assertForbidden();

        $this->assertSame('active', $license->fresh()->status);
    }

    #[Test]
    public function plain_user_without_permissions_is_denied_everywhere(): void
    {
        $user = $this->plainUser();
        $license = License::factory()->active()->create();

        $this->asUser($user)->get(route('licenses.index'))->assertForbidden();
        $this->asUser($user)->get(route('licenses.show', $license))->assertForbidden();
        $this->asUser($user)->post(route('licenses.activate', $license))->assertForbidden();
    }

    #[Test]
    public function unauthorized_attempts_are_audited(): void
    {
        $agent = $this->userWithRole('support_agent');
        $license = License::factory()->active()->create();

        $this->asUser($agent)->post(route('licenses.suspend', $license), ['reason' => 'محاولة غير مصرح']);

        $audit = AuditLog::query()->where('action', 'auth.access.denied')->latest('id')->first();
        $this->assertNotNull($audit);
    }

    #[Test]
    public function verify_endpoint_returns_local_decision(): void
    {
        $manager = $this->userWithRole('operations_manager');
        $license = License::factory()->active()->create();

        $this->asUser($manager)->post(route('licenses.verify', $license))->assertRedirect();

        $this->followingRedirects()->asUser($manager)->post(route('licenses.verify', $license))
            ->assertOk()
            ->assertSee(__('licensing.decision_active'));
    }

    #[Test]
    public function finance_officer_manages_subscriptions_but_not_licenses(): void
    {
        // §9.2: مسؤول مالي — الاشتراكات والفواتير، وعرض التراخيص فقط
        $finance = $this->userWithRole('finance_officer');
        $installation = $this->activeInstallation();

        $this->asUser($finance)->get(route('licenses.index'))->assertOk();
        $this->asUser($finance)->post(route('licenses.store', $installation), $this->licensePayload())->assertForbidden();

        $this->asUser($finance)->post(route('subscriptions.store', $installation), [
            'period_start' => Carbon::parse('2026-01-01T00:00:00Z')->format('Y-m-d\TH:i'),
            'period_end' => Carbon::parse('2026-12-31T00:00:00Z')->format('Y-m-d\TH:i'),
            'external_ref' => 'PO-2026-001',
        ])->assertRedirect();

        $subscription = Subscription::query()->where('installation_id', $installation->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('PO-2026-001', $subscription->external_ref);

        // تجديد الاشتراك — فترة تالية بلا تداخل (الملحق عبر حدث التجديد على القديم)
        $this->asUser($finance)->post(route('subscriptions.renew', $subscription), ['duration_days' => 365])
            ->assertRedirect();

        $this->assertSame(2, Subscription::query()->where('installation_id', $installation->id)->count());
        $renewedEvent = SubscriptionEvent::query()
            ->where('subscription_id', $subscription->id)
            ->where('type', 'renewed')
            ->firstOrFail();
        $renewed = Subscription::query()->findOrFail((string) $renewedEvent->payload['successor_id']);
        $this->assertNotSame($subscription->id, $renewed->id);
        $this->assertSame($subscription->period_end->getTimestamp(), $renewed->period_start->getTimestamp());
        $this->assertSame('active', $renewed->status);

        // إلغاء بسبب إلزامي
        $this->asUser($finance)->post(route('subscriptions.cancel', $renewed), ['reason' => 'إنهاء الخدمة'])
            ->assertRedirect();
        $this->assertSame('cancelled', $renewed->fresh()->status);

        $types = SubscriptionEvent::query()->where('subscription_id', $renewed->id)->pluck('type')->all();
        $this->assertContains('created', $types);
        $this->assertContains('cancelled', $types);
    }

    #[Test]
    public function subscription_links_license_of_same_installation_only(): void
    {
        $manager = $this->userWithRole('operations_manager');
        $installation = $this->activeInstallation();
        $otherInstallation = $this->activeInstallation();

        $license = License::factory()->active()->create(['installation_id' => $otherInstallation->id]);

        $this->asUser($manager)->post(route('subscriptions.store', $installation), [
            'period_start' => Carbon::parse('2026-01-01T00:00:00Z')->format('Y-m-d\TH:i'),
            'period_end' => Carbon::parse('2026-12-31T00:00:00Z')->format('Y-m-d\TH:i'),
            'license_id' => $license->id, // ترخيص تثبيت آخر — مرفوض
        ])->assertSessionHasErrors('license_id');
    }

    #[Test]
    public function subscription_evaluate_expires_past_periods(): void
    {
        $manager = $this->userWithRole('operations_manager');
        $subscription = Subscription::factory()->create([
            'period_start' => Carbon::now()->subDays(60),
            'period_end' => Carbon::now()->subDays(5),
            'status' => 'active',
        ]);

        $this->asUser($manager)->post(route('subscriptions.evaluate', $subscription))->assertRedirect();
        $this->assertSame('expired', $subscription->fresh()->status);

        $types = SubscriptionEvent::query()->where('subscription_id', $subscription->id)->pluck('type')->all();
        $this->assertContains('expired', $types);
    }
}
