<?php

namespace Tests\Unit\Licensing;

use App\Models\User;
use App\Modules\Features\Actions\SetInstallationFeatureOverrideAction;
use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Actions\ActivateLicenseAction;
use App\Modules\Licensing\Actions\ResumeLicenseAction;
use App\Modules\Licensing\Actions\RevokeLicenseAction;
use App\Modules\Licensing\Actions\SuspendLicenseAction;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Services\LicenseDecision;
use App\Modules\Licensing\Services\LicenseSigner;
use App\Modules\Licensing\Services\LicenseVerifier;
use App\Modules\Licensing\Services\SigningKeyService;
use App\Modules\Products\Models\ProductFeature;
use App\Support\Crypto\Ed25519;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبارات M4 — التوقيع الرقمي والتحقق المحلي (خطة التنفيذ §M4، §4.8، مواصفات البناء §7.5):
 * قبول التوقيع الصحيح، رفض المعدَّل، رفض ترخيص تثبيت آخر، السماح والانتهاء بالوقت فقط.
 *
 * شرط القبول: «تحقق محلي من ترخيص موقّع أثناء انقطاع الشبكة ضمن فترة السماح» —
 * LicenseVerifier مكوّن نقي: لا شبكة ولا قاعدة بيانات؛ الفحص على الرمز والمفتاح العام والوقت حصرًا.
 */
final class LicenseTokenTest extends TestCase
{
    private ?User $admin = null;

    /** إصدار ثم تفعيل وتوقيع ترخيص لتثبيت جديد — يعيد الترخيص المفعّل. */
    private function activeLicense(array $overrides = []): License
    {
        $installation = Installation::factory()->create();

        $license = License::factory()->create([
            'installation_id' => $installation->id,
            ...$overrides,
        ]);

        return (new ActivateLicenseAction)($this->admin(), $license);
    }

    /** ممثل واحد لكل الاختبار — تجنب تعارض البريد بين الاستدعاءات. */
    private function admin(): User
    {
        return $this->admin ??= $this->platformAdmin();
    }

    #[Test]
    public function correct_signature_is_accepted_with_full_claims(): void
    {
        $license = $this->activeLicense([
            'limits' => ['max_devices' => 5, 'max_users' => 25],
        ]);

        // ميزة منتج ممكنة + تجاوز تعطيل لميزة أخرى — لقطة الميزات تدخل الرمز
        ProductFeature::factory()->create([
            'product_id' => $license->installation->product_id,
            'key' => 'dashboard',
            'default_enabled' => true,
        ]);
        ProductFeature::factory()->create([
            'product_id' => $license->installation->product_id,
            'key' => 'advanced_reports',
            'default_enabled' => false,
        ]);

        $this->assertNotNull($license->signed_token);
        $this->assertNotNull($license->last_issued_token_kid);

        $key = SigningKeyService::byKid($license->last_issued_token_kid);
        $this->assertNotNull($key);

        // ملاحظة: الرمز وُقّع قبل إنشاء الميزات أعلاه؛ أعد التوقيع لالتقاط اللقطة
        LicenseSigner::sign($license->fresh());

        $decision = LicenseVerifier::verify((string) $license->fresh()->signed_token, $key->publicKeyBytes(), Carbon::parse('2026-02-01T00:00:00Z'));

        $this->assertTrue($decision->signatureValid);
        $this->assertSame(LicenseDecision::VALID, $decision->decision);
        $this->assertSame($license->installation->uid, $decision->claims['installation_uid']);
        $this->assertSame($license->installation->product->code, $decision->claims['product']);
        $this->assertSame(7, $decision->claims['grace_period_days']);
        $this->assertSame(1, $decision->claims['license_version']);
        $this->assertSame(['dashboard'], $decision->claims['features']);
        $this->assertSame(5, $decision->claims['limits']['max_devices']);
        $this->assertSame(25, $decision->claims['limits']['max_users']);
        $this->assertTrue($decision->isOperational());
    }

    #[Test]
    public function tampered_token_is_rejected(): void
    {
        $license = $this->activeLicense();
        $token = (string) $license->signed_token;
        $key = SigningKeyService::byKid($license->last_issued_token_kid);

        // تعديل المحتوى دون إعادة توقيع
        [$h, $p, $s] = explode('.', $token);
        $payload = json_decode(LicenseSigner::b64UrlDecode($p), true);
        $payload['grace_period_days'] = 3650;
        $forged = $h.'.'.LicenseSigner::b64Url((string) json_encode($payload, JSON_UNESCAPED_SLASHES)).'.'.$s;

        $decision = LicenseVerifier::verify($forged, $key->publicKeyBytes());
        $this->assertSame(LicenseDecision::INVALID_SIGNATURE, $decision->decision);

        // تعديل التوقيع نفسه
        $sig = unpack('C*', (string) LicenseSigner::b64UrlDecode($s));
        $sig[1] = $sig[1] ^ 0x01;
        $badSig = $h.'.'.$p.'.'.LicenseSigner::b64Url((string) pack('C*', ...$sig));

        $decision = LicenseVerifier::verify($badSig, $key->publicKeyBytes());
        $this->assertSame(LicenseDecision::INVALID_SIGNATURE, $decision->decision);
    }

    #[Test]
    public function foreign_signing_key_is_rejected(): void
    {
        $license = $this->activeLicense();
        [$otherSecret] = Ed25519::keypair();
        $otherPublic = Ed25519::publicKey($otherSecret);

        $decision = LicenseVerifier::verify((string) $license->signed_token, $otherPublic);
        $this->assertSame(LicenseDecision::INVALID_SIGNATURE, $decision->decision);
    }

    #[Test]
    public function license_of_another_installation_is_rejected_by_binding_check(): void
    {
        $license = $this->activeLicense();
        $key = SigningKeyService::byKid($license->last_issued_token_kid);

        $otherInstallation = Installation::factory()->create();

        $decision = LicenseVerifier::verify(
            (string) $license->signed_token,
            $key->publicKeyBytes(),
            null,
            $otherInstallation->uid,
        );

        $this->assertSame(LicenseDecision::WRONG_INSTALLATION, $decision->decision);
        $this->assertTrue($decision->signatureValid);
    }

    #[Test]
    public function local_verification_during_outage_within_grace_period(): void
    {
        // محاكاة انقطاع كامل: الرمز والمفتاح العام فقط — القرار من الوقت بلا أي اتصال
        $license = $this->activeLicense([
            'ends_at' => Carbon::parse('2026-03-01T00:00:00Z'),
            'grace_period_days' => 7,
        ]);

        $token = (string) $license->signed_token;
        $publicKey = SigningKeyService::byKid($license->last_issued_token_kid)->publicKeyBytes();

        // قبل الانتهاء: نشط كامل
        $decision = LicenseVerifier::verify($token, $publicKey, Carbon::parse('2026-02-28T23:59:00Z'));
        $this->assertSame(LicenseDecision::VALID, $decision->decision);

        // بعد ends_at بيومين: ضمن السماح — تشغيل مستمر مع تحذير (خطة التنفيذ §4.5)
        $decision = LicenseVerifier::verify($token, $publicKey, Carbon::parse('2026-03-03T00:00:00Z'));
        $this->assertSame(LicenseDecision::GRACE, $decision->decision);
        $this->assertContains('within_grace_period', $decision->warnings);
        $this->assertTrue($decision->isOperational());
        $this->assertTrue($decision->isGrace());

        // آخر لحظة سماح: ما زال grace
        $decision = LicenseVerifier::verify($token, $publicKey, Carbon::parse('2026-03-08T00:00:00Z'));
        $this->assertSame(LicenseDecision::GRACE, $decision->decision);

        // بعد نهاية السماح: انتهاء محلي دون أي اتصال
        $decision = LicenseVerifier::verify($token, $publicKey, Carbon::parse('2026-03-08T00:00:01Z'));
        $this->assertSame(LicenseDecision::EXPIRED, $decision->decision);
        $this->assertFalse($decision->isOperational());
    }

    #[Test]
    public function suspended_and_revoked_claims_change_the_local_decision(): void
    {
        $license = $this->activeLicense();
        $publicKey = SigningKeyService::byKid($license->last_issued_token_kid)->publicKeyBytes();

        (new SuspendLicenseAction)($this->admin(), $license, 'عدم السداد');

        // الرمز المحدث (بعد إعادة التوقيع) يعطي suspended
        $decision = LicenseVerifier::verify((string) $license->fresh()->signed_token, $publicKey);
        $this->assertSame(LicenseDecision::SUSPENDED, $decision->decision);
        $this->assertFalse($decision->isOperational());

        (new ResumeLicenseAction)($this->admin(), $license->fresh(), 'تم السداد');
        $decision = LicenseVerifier::verify((string) $license->fresh()->signed_token, $publicKey);
        $this->assertSame(LicenseDecision::VALID, $decision->decision);

        (new RevokeLicenseAction)($this->admin(), $license->fresh(), 'انتهاء العقد');
        $decision = LicenseVerifier::verify((string) $license->fresh()->signed_token, $publicKey);
        $this->assertSame(LicenseDecision::REVOKED, $decision->decision);
    }

    #[Test]
    public function suspended_license_that_passed_grace_is_expired_locally(): void
    {
        $license = $this->activeLicense([
            'ends_at' => Carbon::parse('2026-03-01T00:00:00Z'),
        ]);

        (new SuspendLicenseAction)($this->admin(), $license, 'تعليق');
        $publicKey = SigningKeyService::byKid($license->last_issued_token_kid)->publicKeyBytes();

        // التعليق يمنع التشغيل ضمن الفترة...
        $decision = LicenseVerifier::verify((string) $license->fresh()->signed_token, $publicKey, Carbon::parse('2026-02-20T00:00:00Z'));
        $this->assertSame(LicenseDecision::SUSPENDED, $decision->decision);

        // ...لكن الوقت يفرض الانتهاء بعد السماح حتى للرمز المعلق (انتهاء محلي لا يحتاج اتصالًا — §4.5)
        $decision = LicenseVerifier::verify((string) $license->fresh()->signed_token, $publicKey, Carbon::parse('2026-03-09T00:00:00Z'));
        $this->assertSame(LicenseDecision::EXPIRED, $decision->decision);
    }

    #[Test]
    public function malformed_tokens_and_wrong_algorithm_are_rejected(): void
    {
        $license = $this->activeLicense();
        $publicKey = SigningKeyService::byKid($license->last_issued_token_kid)->publicKeyBytes();

        foreach (['', 'a.b', 'a.b.c', '!!!.!!!.!!!', 'a.b.c.d'] as $bad) {
            $this->assertSame(LicenseDecision::MALFORMED, LicenseVerifier::verify($bad, $publicKey)->decision);
        }

        // alg مختلف — رفض (منع alg confusion)
        $parts = explode('.', (string) $license->signed_token);
        $header = json_decode(LicenseSigner::b64UrlDecode($parts[0]), true);
        $header['alg'] = 'HS256';
        $hs256Token = LicenseSigner::b64Url((string) json_encode($header, JSON_UNESCAPED_SLASHES)).'.'.$parts[1].'.'.$parts[2];
        $this->assertSame(LicenseDecision::MALFORMED, LicenseVerifier::verify($hs256Token, $publicKey)->decision);
    }

    #[Test]
    public function token_not_yet_started_is_pending_start(): void
    {
        $license = $this->activeLicense([
            'starts_at' => Carbon::parse('2026-06-01T00:00:00Z'),
            'ends_at' => Carbon::parse('2027-06-01T00:00:00Z'),
        ]);

        $publicKey = SigningKeyService::byKid($license->last_issued_token_kid)->publicKeyBytes();
        $decision = LicenseVerifier::verify((string) $license->signed_token, $publicKey, Carbon::parse('2026-05-30T00:00:00Z'));
        $this->assertSame(LicenseDecision::PENDING_START, $decision->decision);
    }

    #[Test]
    public function key_rotation_keeps_old_tokens_verifiable_via_kid(): void
    {
        $license = $this->activeLicense();
        $oldKid = $license->last_issued_token_kid;
        $oldToken = (string) $license->signed_token;

        // تدوير: مفتاح جديد يصبح النشط، والقديم يتقاعد لكنه يبقى للتحقق (§4.8)
        SigningKeyService::generate();

        $oldKey = SigningKeyService::byKid($oldKid);
        $this->assertSame('retired', $oldKey->status);

        $decision = LicenseVerifier::verify($oldToken, $oldKey->publicKeyBytes());
        $this->assertSame(LicenseDecision::VALID, $decision->decision);

        // تفعيل ترخيص آخر بعد التدوير يوقّع بالمفتاح الجديد
        $second = $this->activeLicense();
        $this->assertNotSame($oldKid, $second->last_issued_token_kid);
    }

    #[Test]
    public function zero_grace_license_expires_locally_at_ends_at(): void
    {
        $license = $this->activeLicense([
            'ends_at' => Carbon::parse('2026-03-01T00:00:00Z'),
            'grace_period_days' => 0,
        ]);

        $publicKey = SigningKeyService::byKid($license->last_issued_token_kid)->publicKeyBytes();

        $decision = LicenseVerifier::verify((string) $license->signed_token, $publicKey, Carbon::parse('2026-02-28T23:59:59Z'));
        $this->assertSame(LicenseDecision::VALID, $decision->decision);

        $decision = LicenseVerifier::verify((string) $license->signed_token, $publicKey, Carbon::parse('2026-03-01T00:00:01Z'));
        $this->assertSame(LicenseDecision::EXPIRED, $decision->decision);
    }

    #[Test]
    public function feature_override_is_reflected_in_next_signed_token(): void
    {
        // FR-FEAT-002: التجاوز ينعكس في الترخيص الموقّع التالي (مواصفات البناء §9.1)
        $license = $this->activeLicense();

        ProductFeature::factory()->create([
            'product_id' => $license->installation->product_id,
            'key' => 'dashboard',
            'default_enabled' => true,
        ]);

        LicenseSigner::sign($license->fresh());
        $this->assertSame(['dashboard'], $license->fresh()->features);

        // تجاوز: تعطيل الميزة الممكنة افتراضيًا
        $feature = ProductFeature::query()->where('key', 'dashboard')->firstOrFail();
        (new SetInstallationFeatureOverrideAction)($this->admin(), $license->installation, $feature, false);

        // لا إعادة توقيع تلقائية — الرمز القديم يحمل اللقطة القديمة
        $this->assertSame(['dashboard'], $license->fresh()->features);

        // التوقيع القادم (تجديد/تمديد/تفعيل) يلتقط التجاوز
        LicenseSigner::sign($license->fresh());
        $this->assertSame([], $license->fresh()->features);
        $this->assertSame([], EffectiveFeatures::enabledKeys($license->installation->refresh()));
    }
}
