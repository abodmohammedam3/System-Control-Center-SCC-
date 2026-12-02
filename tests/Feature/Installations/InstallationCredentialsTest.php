<?php

namespace Tests\Feature\Installations;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M3 (خطة التنفيذ §8-M3، §4.8): Credentials مربوطة بتثبيت،
 * السر يعرض مرة واحدة عند الإنشاء/التدوير ويُخزَّن مشفراً،
 * تدوير بفترة تداخل، وإلغاء الاعتماد يمنع استخدامه نهائياً.
 */
final class InstallationCredentialsTest extends TestCase
{
    #[Test]
    public function admin_can_create_credential_and_secret_is_shown_once(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();

        $response = $this->asUser($admin)->post(route('installations.credentials.store', $installation), []);

        $response->assertRedirect(route('installations.show', $installation));
        $response->assertSessionHas('secret_once');
        $response->assertSessionHas('secret_key_id');

        $secret = session('secret_once');
        $this->assertNotEmpty($secret);
        $this->assertSame(64, mb_strlen($secret)); // 32 بايت hex

        $credential = InstallationCredential::query()->where('installation_id', $installation->id)->latest('id')->first();
        $this->assertNotNull($credential);
        $this->assertStringStartsWith('scc_', $credential->key_id);
        $this->assertSame('active', $credential->status);
        $this->assertTrue($credential->isUsable());

        // السر مشفر في السكون — القيمة المخزنة ليست النص الخام، وفك التشفير يعيدها
        $rawInDb = (string) DB::table('installation_credentials')->where('id', $credential->id)->value('secret_encrypted');
        $this->assertStringNotContainsString($secret, $rawInDb);
        $this->assertSame($secret, Crypt::decryptString($rawInDb));

        // العرض مرة واحدة: أول تحميل للصفحة بعد الإنشاء يعرض السر (flash)...
        $this->asUser($admin)->get(route('installations.show', $installation))
            ->assertOk()
            ->assertSee($secret);

        // ...وكل تحميل لاحق لا يحمله إطلاقاً، ولا يوجد أي مسار استرجاع
        $this->asUser($admin)->get(route('installations.show', $installation))
            ->assertOk()
            ->assertDontSee($secret);
    }

    #[Test]
    public function credential_secret_never_appears_in_audit_log(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();

        $this->asUser($admin)->post(route('installations.credentials.store', $installation), []);
        $secret = session('secret_once');

        $audits = AuditLog::query()->where('action', 'credentials.created')->get();
        $this->assertTrue($audits->isNotEmpty());

        foreach ($audits as $audit) {
            $payload = json_encode([$audit->old_values, $audit->new_values, $audit->context]);
            $this->assertStringNotContainsString((string) $secret, (string) $payload);
        }

        $created = $audits->last();
        $this->assertArrayHasKey('key_id', $created->new_values);
        $this->assertArrayNotHasKey('secret', $created->new_values);
        $this->assertArrayNotHasKey('secret_encrypted', $created->new_values);
    }

    #[Test]
    public function key_ids_are_unique(): void
    {
        $installation = Installation::factory()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        $this->expectException(UniqueConstraintViolationException::class);

        InstallationCredential::query()->create([
            'installation_id' => $installation->id,
            'key_id' => $credential->key_id,
            'secret_encrypted' => 'another-secret-value',
        ]);
    }

    #[Test]
    public function credential_is_bound_to_its_installation(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();
        $otherInstallation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $otherInstallation->id]);

        // تدوير اعتماد تثبيت آخر عبر مسار هذا التثبيت يُرفض
        $this->asUser($admin)->post(route('installations.credentials.rotate', [$installation, $credential]), [
            'reason' => 'محاولة تدوير اعتماد لا يتبع التثبيت',
        ])->assertSessionHasErrors('credential');

        // إلغاء اعتماد تثبيت آخر عبر مسار هذا التثبيت يُرفض
        $this->asUser($admin)->post(route('installations.credentials.revoke', [$installation, $credential]), [
            'reason' => 'محاولة إلغاء اعتماد لا يتبع التثبيت',
        ])->assertSessionHasErrors('credential');

        $credential->refresh();
        $this->assertSame('active', $credential->status);
        $this->assertSame($otherInstallation->id, $credential->installation_id);
    }

    #[Test]
    public function rotation_creates_new_active_credential_and_old_one_stays_usable_during_overlap(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();
        $old = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        $this->asUser($admin)->post(route('installations.credentials.rotate', [$installation, $old]), [
            'reason' => 'تدوير دوري للأسرار وفق سياسة الأمان',
        ])->assertRedirect();

        $old->refresh();
        $this->assertSame('rotating', $old->status);
        $this->assertNotNull($old->rotated_at);
        $this->assertNotNull($old->expires_at);
        // فترة التداخل الافتراضية 48 ساعة (config scc.credentials.rotation_overlap_hours)
        $this->assertTrue($old->expires_at->greaterThan(now()->addHours(47)));
        $this->assertTrue($old->isUsable());

        $new = InstallationCredential::query()
            ->where('installation_id', $installation->id)
            ->where('id', '!=', $old->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($new);
        $this->assertSame('active', $new->status);
        $this->assertNotSame($old->key_id, $new->key_id);
        $this->assertNotSame($old->secret_encrypted, $new->secret_encrypted);
        $this->assertTrue($new->isUsable());

        // مفتاحان صالحان أثناء التدوير (مواصفات البناء §5)
        $this->assertSame(
            2,
            InstallationCredential::query()
                ->where('installation_id', $installation->id)
                ->whereIn('status', ['active', 'rotating'])
                ->count(),
        );

        $audit = AuditLog::query()->where('action', 'credentials.rotated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame($new->key_id, $audit->new_values['new_key_id']);
        $this->assertSame('rotating', $audit->new_values['status']);
        $this->assertSame('تدوير دوري للأسرار وفق سياسة الأمان', $audit->context['reason']);
    }

    #[Test]
    public function revoking_credential_prevents_its_use(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        $this->assertTrue($credential->isUsable());

        $this->asUser($admin)->post(route('installations.credentials.revoke', [$installation, $credential]), [
            'reason' => 'اشتباه بتسريب المفتاح — إلغاء فوري',
        ])->assertRedirect();

        $credential->refresh();
        $this->assertSame('revoked', $credential->status);
        $this->assertNotNull($credential->revoked_at);
        $this->assertSame('اشتباه بتسريب المفتاح — إلغاء فوري', $credential->revoked_reason);
        $this->assertFalse($credential->isUsable());

        $audit = AuditLog::query()->where('action', 'credentials.revoked')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('active', $audit->old_values['status']);
        $this->assertSame('revoked', $audit->new_values['status']);
        $this->assertSame('اشتباه بتسريب المفتاح — إلغاء فوري', $audit->context['reason']);
    }

    #[Test]
    public function revoked_credential_is_terminal(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->revoked()->create(['installation_id' => $installation->id]);

        // لا تدوير لاعتماد ملغى
        $this->asUser($admin)->post(route('installations.credentials.rotate', [$installation, $credential]), [
            'reason' => 'محاولة تدوير اعتماد ملغى',
        ])->assertSessionHasErrors('credential');

        // ولا إلغاء ثانية
        $this->asUser($admin)->post(route('installations.credentials.revoke', [$installation, $credential]), [
            'reason' => 'محاولة إلغاء مكررة',
        ])->assertSessionHasErrors('credential');

        $credential->refresh();
        $this->assertSame('revoked', $credential->status);
    }

    #[Test]
    public function expired_credential_is_not_usable(): void
    {
        $installation = Installation::factory()->create();
        $expired = InstallationCredential::factory()->expired()->create(['installation_id' => $installation->id]);

        $this->assertSame('active', $expired->status);
        $this->assertFalse($expired->isUsable());
    }

    #[Test]
    public function support_agent_can_view_but_not_manage_credentials(): void
    {
        $agent = $this->userWithRole('support_agent');
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        $this->asUser($agent)->get(route('installations.show', $installation))->assertOk();

        $this->asUser($agent)->post(route('installations.credentials.store', $installation), [])->assertForbidden();
        $this->asUser($agent)->post(route('installations.credentials.rotate', [$installation, $credential]), [
            'reason' => 'تدوير من الدعم',
        ])->assertForbidden();
        $this->asUser($agent)->post(route('installations.credentials.revoke', [$installation, $credential]), [
            'reason' => 'إلغاء من الدعم',
        ])->assertForbidden();
    }

    #[Test]
    public function plain_user_cannot_access_credential_routes(): void
    {
        $user = $this->plainUser();
        $installation = Installation::factory()->active()->create();

        $this->asUser($user)->get(route('installations.credentials.create', $installation))->assertForbidden();
        $this->asUser($user)->post(route('installations.credentials.store', $installation), [])->assertForbidden();
    }
}
