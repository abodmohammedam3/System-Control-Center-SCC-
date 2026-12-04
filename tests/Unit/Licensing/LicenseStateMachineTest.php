<?php

namespace Tests\Unit\Licensing;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Actions\ActivateLicenseAction;
use App\Modules\Licensing\Actions\EvaluateLicenseStatusAction;
use App\Modules\Licensing\Actions\ExtendLicenseAction;
use App\Modules\Licensing\Actions\IssueLicenseAction;
use App\Modules\Licensing\Actions\RenewLicenseAction;
use App\Modules\Licensing\Actions\ResumeLicenseAction;
use App\Modules\Licensing\Actions\RevokeLicenseAction;
use App\Modules\Licensing\Actions\SuspendLicenseAction;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبارات M4 — آلة حالة الترخيص (خطة التنفيذ §7، مواصفات البناء §6.2):
 * منع الترخيص Active المزدوج، السماح والانتهاء، التجديد، رفض الانتقالات غير المسجلة،
 * Audit لكل انتقال ناجح ومرفوض، والتنبيهات 30/14/7/1 مرة واحدة لكل عتبة.
 */
final class LicenseStateMachineTest extends TestCase
{
    private ?User $admin = null;

    private function admin(): User
    {
        return $this->admin ??= $this->platformAdmin();
    }

    private function license(array $overrides = []): License
    {
        return License::factory()->create($overrides);
    }

    #[Test]
    public function activation_transitions_draft_to_active_and_signs_token(): void
    {
        $license = $this->license();

        $this->assertSame('draft', $license->status);
        $this->assertNull($license->signed_token);

        $activated = (new ActivateLicenseAction)($this->admin(), $license);

        $this->assertSame('active', $activated->status);
        $this->assertNotNull($activated->signed_token);
        $this->assertNotNull($activated->activated_at);
        $this->assertSame(1, $activated->version);

        // أحداث الترخيص — التفعيل (الإصدار عبر المصنع هنا لا يمر بـ IssueLicenseAction)
        $types = LicenseEvent::query()->where('license_id', $activated->id)->orderBy('id')->pluck('type')->all();
        $this->assertSame(['activated'], $types);

        // Audit للانتقال
        $audit = AuditLog::query()->where('action', 'licenses.status_changed')
            ->where('entity_id', (string) $activated->id)->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('draft', $audit->old_values['status']);
        $this->assertSame('active', $audit->new_values['status']);
    }

    #[Test]
    public function duplicate_active_license_for_same_installation_is_rejected(): void
    {
        // بند اختبارات M4: منع ترخيص Active مزدوج للتثبيت نفسه
        $installation = Installation::factory()->create();
        $first = License::factory()->create(['installation_id' => $installation->id]);
        (new ActivateLicenseAction)($this->admin(), $first);

        $second = License::factory()->create(['installation_id' => $installation->id]);

        $this->expectException(ValidationException::class);
        (new ActivateLicenseAction)($this->admin(), $second);
    }

    #[Test]
    public function duplicate_draft_license_is_rejected_at_issue(): void
    {
        // ترخيص غير نهائي واحد لكل تثبيت — الإصدار الثاني يرفض قبل التفعيل
        $installation = Installation::factory()->create();
        License::factory()->create(['installation_id' => $installation->id, 'status' => 'active']);

        $this->expectException(ValidationException::class);
        (new IssueLicenseAction)(
            $this->admin(),
            $installation,
            Carbon::parse('2026-01-01T00:00:00Z'),
            Carbon::parse('2027-01-01T00:00:00Z'),
        );
    }

    #[Test]
    public function new_license_can_be_issued_after_revocation(): void
    {
        $installation = Installation::factory()->create();
        $first = License::factory()->create(['installation_id' => $installation->id]);
        (new RevokeLicenseAction)($this->admin(), $first, 'إبطال تجريبي');

        $second = (new IssueLicenseAction)(
            $this->admin(),
            $installation,
            Carbon::parse('2026-01-01T00:00:00Z'),
            Carbon::parse('2027-01-01T00:00:00Z'),
        );

        $this->assertSame('draft', $second->status);
        $this->assertNotSame($first->id, $second->id);
    }

    #[Test]
    public function issue_validates_period_and_grace_range(): void
    {
        $installation = Installation::factory()->create();

        // نهاية قبل البداية
        try {
            (new IssueLicenseAction)(
                $this->admin(),
                $installation,
                Carbon::parse('2026-01-02T00:00:00Z'),
                Carbon::parse('2026-01-01T00:00:00Z'),
            );
            $this->fail('يجب رفض الفترة المقلوبة');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // سماح خارج النطاق
        $this->expectException(ValidationException::class);
        (new IssueLicenseAction)(
            $this->admin(),
            $installation,
            Carbon::parse('2026-01-01T00:00:00Z'),
            Carbon::parse('2027-01-01T00:00:00Z'),
            31,
        );
    }

    #[Test]
    public function unregistered_transitions_are_rejected_and_audited(): void
    {
        // revoked → أي شيء مرفوض (نهائية — خطة التنفيذ §7)
        $revoked = $this->license(['status' => 'revoked', 'revoked_at' => now(), 'revoked_reason' => 'إبطال']);

        try {
            (new ActivateLicenseAction)($this->admin(), $revoked);
            $this->fail('يجب رفض التفعيل بعد الإبطال');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $audit = AuditLog::query()->where('action', 'licenses.status_rejected')
            ->where('entity_id', (string) $revoked->id)->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('active', $audit->new_values['attempted']);

        // مسودة → تعليق مرفوض (مسار التعليق من active فقط)
        $draft = $this->license(['status' => 'draft']);
        try {
            (new SuspendLicenseAction)($this->admin(), $draft, 'سبب');
            $this->fail('يجب رفض تعليق مسودة');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    #[Test]
    public function grace_is_entered_at_ends_at_and_expires_after_grace_window(): void
    {
        // بند اختبارات M4: اختبار السماح والانتهاء — 7×24 ساعة UTC
        $license = $this->license([
            'status' => 'active',
            'starts_at' => Carbon::parse('2026-01-01T00:00:00Z'),
            'ends_at' => Carbon::parse('2026-03-01T00:00:00Z'),
            'grace_period_days' => 7,
        ]);

        // قبل الانتهاء (بما فيها اللحظة نفسها): لا تغيير — grace تبدأ بعد ends_at صرامةً
        $same = (app(EvaluateLicenseStatusAction::class))(null, $license, Carbon::parse('2026-03-01T00:00:00Z'));
        $this->assertSame('active', $same->status);

        // أول لحظة تجاوز: دخول السماح
        $grace = (app(EvaluateLicenseStatusAction::class))(null, $license, Carbon::parse('2026-03-01T00:00:01Z'));
        $this->assertSame('grace', $grace->status);
        $this->assertNotNull($grace->grace_started_at);

        $types = LicenseEvent::query()->where('license_id', $license->id)->pluck('type')->all();
        $this->assertContains('grace_entered', $types);

        // داخل السماح: ما زال grace
        $still = (app(EvaluateLicenseStatusAction::class))(null, $license->fresh(), Carbon::parse('2026-03-08T00:00:00Z'));
        $this->assertSame('grace', $still->status);

        // بعد السماح: انتهاء + تثبيت نشط ينتقل expired آليًا (§7)
        $installation = $license->installation;
        $installation->forceFill(['status' => 'active', 'activated_at' => now()])->save();

        $expired = (app(EvaluateLicenseStatusAction::class))(null, $license->fresh(), Carbon::parse('2026-03-08T00:00:01Z'));
        $this->assertSame('expired', $expired->status);
        $this->assertNotNull($expired->expired_at);
        $this->assertSame('expired', $installation->fresh()->status);

        $types = LicenseEvent::query()->where('license_id', $license->id)->pluck('type')->all();
        $this->assertContains('expired', $types);
    }

    #[Test]
    public function zero_grace_expires_immediately_at_ends_at(): void
    {
        $license = $this->license([
            'status' => 'active',
            'ends_at' => Carbon::parse('2026-03-01T00:00:00Z'),
            'grace_period_days' => 0,
        ]);

        $expired = (app(EvaluateLicenseStatusAction::class))(null, $license, Carbon::parse('2026-03-01T00:00:01Z'));
        $this->assertSame('expired', $expired->status);
    }

    #[Test]
    public function draft_suspended_and_revoked_licenses_do_not_transition_by_time(): void
    {
        foreach (['draft', 'suspended', 'revoked'] as $status) {
            $license = $this->license([
                'status' => $status,
                'ends_at' => Carbon::parse('2020-01-01T00:00:00Z'),
                'grace_period_days' => 0,
            ]);

            $result = (app(EvaluateLicenseStatusAction::class))(null, $license, Carbon::parse('2026-06-01T00:00:00Z'));
            $this->assertSame($status, $result->status, "الحالة $status لا تنتقل زمنيًا");
        }
    }

    #[Test]
    public function renewal_from_expired_returns_to_active_with_new_period(): void
    {
        // بند اختبارات M4: اختبار التجديد — expired → active بعد التجديد (§7)
        $installation = Installation::factory()->create(['status' => 'expired', 'activated_at' => now()->subDays(30)]);
        $license = $this->license([
            'installation_id' => $installation->id,
            'status' => 'expired',
            'ends_at' => Carbon::parse('2026-01-01T00:00:00Z'),
            'version' => 3,
        ]);

        $renewed = (new RenewLicenseAction)($this->admin(), $license, 365, null, 'تجديد سنوي');

        $this->assertSame('active', $renewed->status);
        $this->assertSame(Carbon::parse('2026-01-01T00:00:00Z')->getTimestamp(), $renewed->starts_at->getTimestamp());
        $this->assertSame(Carbon::parse('2027-01-01T00:00:00Z')->getTimestamp(), $renewed->ends_at->getTimestamp());
        $this->assertSame(4, $renewed->version);
        $this->assertNotNull($renewed->signed_token);

        // أثر التجديد على التثبيت المنتهي
        $this->assertSame('active', $installation->fresh()->status);

        $types = LicenseEvent::query()->where('license_id', $license->id)->pluck('type')->all();
        $this->assertContains('renewed', $types);

        $audit = AuditLog::query()->where('action', 'licenses.renewed')
            ->where('entity_id', (string) $license->id)->latest('id')->first();
        $this->assertNotNull($audit);
    }

    #[Test]
    public function renewal_of_suspended_license_keeps_it_suspended(): void
    {
        $license = $this->license(['status' => 'suspended', 'suspend_reason' => 'مراجعة']);

        $renewed = (new RenewLicenseAction)($this->admin(), $license, 30);

        $this->assertSame('suspended', $renewed->status);
        // الفترة تجددت رغم بقاء التعليق — الاستئناف مسار صريح
        $this->assertTrue($renewed->ends_at->gt(Carbon::parse('2027-01-01T00:00:00Z')));
    }

    #[Test]
    public function renewal_of_revoked_license_is_rejected(): void
    {
        $license = $this->license(['status' => 'revoked', 'revoked_at' => now(), 'revoked_reason' => 'إبطال']);

        $this->expectException(ValidationException::class);
        (new RenewLicenseAction)($this->admin(), $license, 30);
    }

    #[Test]
    public function extension_within_grace_returns_license_to_active(): void
    {
        $license = $this->license([
            'status' => 'grace',
            'ends_at' => Carbon::parse('2026-03-01T00:00:00Z'),
            'grace_started_at' => Carbon::parse('2026-03-01T00:00:00Z'),
            'grace_period_days' => 7,
        ]);

        $extended = (new ExtendLicenseAction)($this->admin(), $license, 30, 'اتفاق موسع');

        $this->assertSame('active', $extended->status);
        $this->assertNull($extended->grace_started_at);
        $this->assertSame(Carbon::parse('2026-03-31T00:00:00Z')->getTimestamp(), $extended->ends_at->getTimestamp());
        $this->assertNotNull($extended->signed_token);

        $types = LicenseEvent::query()->where('license_id', $license->id)->pluck('type')->all();
        $this->assertContains('extended', $types);
    }

    #[Test]
    public function extension_is_rejected_from_terminal_or_draft_statuses(): void
    {
        foreach (['draft', 'expired', 'revoked'] as $status) {
            $license = $this->license(['status' => $status]);
            try {
                (new ExtendLicenseAction)($this->admin(), $license, 30);
                $this->fail("يجب رفض التمديد من حالة $status");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    #[Test]
    public function suspension_requires_reason_and_resumes_back_to_active(): void
    {
        $license = $this->license(['status' => 'active']);

        try {
            (new SuspendLicenseAction)($this->admin(), $license, '   ');
            $this->fail('السبب إلزامي للتعليق');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $suspended = (new SuspendLicenseAction)($this->admin(), $license, 'عدم السداد');
        $this->assertSame('suspended', $suspended->status);
        $this->assertSame('عدم السداد', $suspended->suspend_reason);
        $this->assertNotNull($suspended->signed_token);

        $resumed = (new ResumeLicenseAction)($this->admin(), $suspended, 'تم السداد');
        $this->assertSame('active', $resumed->status);
        $this->assertNull($resumed->suspend_reason);

        $types = LicenseEvent::query()->where('license_id', $license->id)->pluck('type')->all();
        $this->assertSame(['suspended', 'resumed'], $types);
    }

    #[Test]
    public function revocation_is_final_from_any_non_terminal_status(): void
    {
        foreach (['draft', 'active', 'grace', 'suspended'] as $status) {
            $license = $this->license(['status' => $status]);
            $revoked = (new RevokeLicenseAction)($this->admin(), $license, 'سبب الإبطال '.$status);

            $this->assertSame('revoked', $revoked->status);
            $this->assertNotNull($revoked->revoked_at);

            try {
                (new ResumeLicenseAction)($this->admin(), $revoked->fresh(), 'محاولةعودة');
                $this->fail('الإبطال نهائي');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    #[Test]
    public function expiry_warnings_fire_once_per_threshold(): void
    {
        // مواصفات البناء §9.1: تنبيهات قبل الانتهاء بـ 30/14/7/1 أيام — مرة واحدة لكل عتبة
        $license = $this->license([
            'status' => 'active',
            'ends_at' => Carbon::parse('2026-04-01T00:00:00Z'),
        ]);

        $at = Carbon::parse('2026-03-03T00:00:00Z'); // متبقٍ 29 يومًا → عتبة 30
        (app(EvaluateLicenseStatusAction::class))(null, $license, $at);
        (app(EvaluateLicenseStatusAction::class))(null, $license, $at);

        $warnings = LicenseEvent::query()->where('license_id', $license->id)->where('type', 'expiry_warning')->get();
        $this->assertCount(1, $warnings);
        $this->assertSame(30, $warnings[0]->payload['threshold_days']);

        $at14 = Carbon::parse('2026-03-19T00:00:00Z'); // متبقٍ 13 يومًا → عتبة 14
        (app(EvaluateLicenseStatusAction::class))(null, $license->fresh(), $at14);

        $warnings = LicenseEvent::query()->where('license_id', $license->id)->where('type', 'expiry_warning')->get();
        $this->assertCount(2, $warnings);
        $this->assertSame(14, $warnings[1]->payload['threshold_days']);

        // عتبات متعددة دفعة واحدة (7 و1)
        $at1 = Carbon::parse('2026-03-31T12:00:00Z'); // متبقٍ أقل من يوم → عتبتا 7 و1
        (app(EvaluateLicenseStatusAction::class))(null, $license->fresh(), $at1);

        $warnings = LicenseEvent::query()->where('license_id', $license->id)->where('type', 'expiry_warning')->get();
        $this->assertCount(4, $warnings);
        $thresholds = $warnings->pluck('payload.threshold_days')->all();
        $this->assertSame([30, 14, 7, 1], $thresholds);
    }

    #[Test]
    public function limits_are_validated_at_issue(): void
    {
        // حدود الاستخدام تدخل الرمز الموقّع وتقبل أعدادًا موجبة فقط
        $installation = Installation::factory()->create();
        $license = (new IssueLicenseAction)(
            $this->admin(),
            $installation,
            Carbon::parse('2026-01-01T00:00:00Z'),
            Carbon::parse('2027-01-01T00:00:00Z'),
            7,
            ['max_devices' => 10, 'max_users' => 50],
        );

        (new ActivateLicenseAction)($this->admin(), $license);

        $this->assertSame(10, $license->fresh()->limits['max_devices']);
        $this->assertSame(50, $license->fresh()->limits['max_users']);
    }
}
