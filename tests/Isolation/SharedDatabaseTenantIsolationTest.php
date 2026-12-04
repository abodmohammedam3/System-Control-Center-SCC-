<?php

namespace Tests\Isolation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Scc\Connector\Tenancy\TenantConnectionResolver;
use Scc\Connector\Tenancy\TenantContext;
use Scc\Connector\Tenancy\TenantContextRequiredException;
use Scc\Connector\Tenancy\TenantExportResult;
use Scc\Connector\Tenancy\TenantIsolationViolationException;
use Tests\Isolation\Fixtures\IsoArchive;
use Tests\Isolation\Fixtures\IsoArchiveItemsJob;
use Tests\Isolation\Fixtures\IsoItem;
use Tests\Isolation\Fixtures\IsoItemsExport;
use Tests\Isolation\Fixtures\IsoTenant;
use Tests\TestCase;

/**
 * عزل القاعدة المشتركة (shared_database + tenant_id) — بند قبول M11: «اختبارات
 * عزل القراءة والكتابة والتعديل والحذف والعلاقات والمهام الخلفية ناجحة في
 * النموذجين». مواصفات البناء §10 (Shared Database): «Global Scope إلزامي على كل
 * Model خاص بعميل، مع منع الإدخال بدون tenant، واختبارات آلية تثبت أن عميلاً لا
 * يقرأ أو يكتب بيانات عميل آخر (قراءة، تعديل، حذف، علاقات، Jobs في الطوابير)».
 * التنفيذ في الحزمة المرجعية (TenantContext/TenantScope/BelongsToTenant/
 * TenantAwareJob/TenantAwareExport) — SCC ذاته بياناته إدارية.
 */
final class SharedDatabaseTenantIsolationTest extends TestCase
{
    private IsoTenant $alpha;

    private IsoTenant $beta;

    private string $exportDir;

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::forget();

        Schema::create('iso_tenants', function ($table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('name', 150);
            $table->timestamps();
        });
        Schema::create('iso_items', function ($table): void {
            $table->id();
            $table->string('tenant_id', 100)->index();
            $table->string('name', 150);
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();
        });
        Schema::create('iso_archives', function ($table): void {
            $table->id();
            $table->string('tenant_id', 100)->index();
            $table->string('item_name', 150);
            $table->unsignedBigInteger('item_value')->default(0);
            $table->timestamps();
        });

        $this->alpha = IsoTenant::query()->create(['key' => 'alpha', 'name' => 'Alpha Trading LLC']);
        $this->beta = IsoTenant::query()->create(['key' => 'beta', 'name' => 'Beta Logistics Inc.']);

        $this->exportDir = storage_path('app/scc-exports');
    }

    protected function tearDown(): void
    {
        TenantContext::forget();

        Schema::dropIfExists('iso_archives');
        Schema::dropIfExists('iso_items');
        Schema::dropIfExists('iso_tenants');

        if (is_dir($this->exportDir)) {
            foreach (glob($this->exportDir.'/*.csv') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->exportDir);
        }

        parent::tearDown();
    }

    /** بيانات أساس: بنودان لـ alpha وبند واحد لـ beta. */
    private function seedTwoTenants(): void
    {
        TenantContext::run(['tenant_key' => 'alpha'], function (): void {
            IsoItem::query()->create(['name' => 'alpha-order-1', 'value' => 100]);
            IsoItem::query()->create(['name' => 'alpha-order-2', 'value' => 250]);
        });
        TenantContext::run(['tenant_key' => 'beta'], function (): void {
            IsoItem::query()->create(['name' => 'beta-order-1', 'value' => 999]);
        });
    }

    // ---------------------------------------------------------------- الحرس

    public function test_query_without_context_is_rejected(): void
    {
        $this->seedTwoTenants();

        $this->expectException(TenantContextRequiredException::class);
        $this->expectExceptionMessage('tenant context');

        IsoItem::count();
    }

    public function test_insert_without_tenant_is_rejected(): void
    {
        $this->expectException(TenantContextRequiredException::class);

        // مواصفات البناء §10: «مع منع الإدخال بدون tenant».
        IsoItem::query()->create(['name' => 'orphan', 'value' => 0]);
    }

    public function test_unknown_strategy_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TenantContext::activate('alpha', 'by_ip_header');
    }

    // ------------------------------------------------------------- الكتابة

    public function test_create_fills_tenant_from_context(): void
    {
        $item = TenantContext::run(['tenant_key' => 'alpha'], fn (): IsoItem => IsoItem::query()->create(['name' => 'first', 'value' => 5]));

        $this->assertSame('alpha', $item->tenant_id);
        $this->assertSame(1, DB::table('iso_items')->count());
    }

    public function test_cross_tenant_declaration_is_rejected(): void
    {
        // سياق beta لا يجوز أن ينشئ سجلاً يصرّح بـ tenant_id الخاص بـ alpha.
        $this->expectException(TenantIsolationViolationException::class);

        TenantContext::run(['tenant_key' => 'beta'], function (): void {
            IsoItem::query()->create(['name' => 'spoofed', 'tenant_id' => 'alpha', 'value' => 1]);
        });
    }

    // ------------------------------------------------------------- القراءة

    public function test_scoped_read_isolation(): void
    {
        $this->seedTwoTenants();

        [$alphaCount, $alphaIds] = TenantContext::run(['tenant_key' => 'alpha'], function (): array {
            return [IsoItem::count(), IsoItem::pluck('tenant_id')->all()];
        });
        $this->assertSame(2, $alphaCount);
        $this->assertSame(['alpha', 'alpha'], $alphaIds);

        [$betaCount, $betaNames] = TenantContext::run(['tenant_key' => 'beta'], function (): array {
            return [IsoItem::count(), IsoItem::pluck('name')->all()];
        });
        $this->assertSame(1, $betaCount);
        $this->assertNotContains('alpha-order-1', $betaNames);

        // الوصول المباشر لسجل المستأجر الآخر مستحيل حتى بالمعرف.
        $betaId = DB::table('iso_items')->where('name', 'beta-order-1')->value('id');
        $seenByAlpha = TenantContext::run(['tenant_key' => 'alpha'], fn (): ?IsoItem => IsoItem::query()->find($betaId));
        $this->assertNull($seenByAlpha);
    }

    // ------------------------------------------------------------- التعديل

    public function test_scoped_update_isolation(): void
    {
        $this->seedTwoTenants();
        $alphaId = DB::table('iso_items')->where('name', 'alpha-order-1')->value('id');

        // beta يعدّل بمعرف alpha — الاستعلام المقيد لا يطابق صفوفاً.
        $affected = TenantContext::run(['tenant_key' => 'beta'], fn (): int => IsoItem::query()->whereKey((int) $alphaId)->update(['value' => 12345]));
        $this->assertSame(0, $affected);
        $this->assertSame(100, (int) DB::table('iso_items')->where('id', $alphaId)->value('value'));

        // التحميل تحت سياق المستأجر الآخر مستحيل — لا نسخة قابلة للتعديل.
        $loaded = TenantContext::run(['tenant_key' => 'beta'], fn (): ?IsoItem => IsoItem::query()->find($alphaId));
        $this->assertNull($loaded);

        // alpha يعدّل سجله — يعمل.
        $affectedOwn = TenantContext::run(['tenant_key' => 'alpha'], fn (): int => IsoItem::query()->whereKey((int) $alphaId)->update(['value' => 111]));
        $this->assertSame(1, $affectedOwn);
        $this->assertSame(111, (int) DB::table('iso_items')->where('id', $alphaId)->value('value'));
    }

    // ------------------------------------------------------------- الحذف

    public function test_scoped_delete_isolation(): void
    {
        $this->seedTwoTenants();
        $alphaId = (int) DB::table('iso_items')->where('name', 'alpha-order-1')->value('id');

        $deleted = TenantContext::run(['tenant_key' => 'beta'], fn (): int => IsoItem::query()->whereKey($alphaId)->delete());
        $this->assertSame(0, $deleted);
        $this->assertSame(1, (int) DB::table('iso_items')->where('id', $alphaId)->count());

        $deletedOwn = TenantContext::run(['tenant_key' => 'alpha'], fn (): int => IsoItem::query()->whereKey($alphaId)->delete());
        $this->assertSame(1, $deletedOwn);
        $this->assertSame(0, (int) DB::table('iso_items')->where('id', $alphaId)->count());
    }

    public function test_instance_save_of_foreign_tenant_row_is_rejected(): void
    {
        $this->seedTwoTenants();
        $alphaId = (int) DB::table('iso_items')->where('name', 'alpha-order-1')->value('id');

        // نسخة مبنية يدوياً تدّعي سجل alpha مع exists=true — حرس updating يرفض
        // قبل أي SQL (فشل مغلق: الأصل الأصلي غير متطابق مع السياق).
        $stolen = (new IsoItem)->forceFill(['id' => $alphaId, 'tenant_id' => 'alpha', 'name' => 'alpha-order-1', 'value' => 500]);
        $stolen->exists = true;

        $this->expectException(TenantIsolationViolationException::class);

        TenantContext::run(['tenant_key' => 'beta'], fn (): bool => $stolen->save());
    }

    public function test_instance_save_of_own_tenant_row_works(): void
    {
        $this->seedTwoTenants();
        $alphaId = (int) DB::table('iso_items')->where('name', 'alpha-order-1')->value('id');

        $updated = TenantContext::run(['tenant_key' => 'alpha'], function () use ($alphaId): bool {
            $item = IsoItem::query()->findOrFail($alphaId);
            $item->value = 333;

            return $item->save();
        });

        $this->assertTrue($updated);
        $this->assertSame(333, (int) DB::table('iso_items')->where('id', $alphaId)->value('value'));
    }

    // ------------------------------------------------------------- العلاقات

    public function test_relations_are_scoped(): void
    {
        $this->seedTwoTenants();

        // alpha عبر علاقة hasMany على سجل المستأجر — بنوده حصراً.
        $alphaItems = TenantContext::run(['tenant_key' => 'alpha'], fn () => $this->alpha->items()->count());
        $this->assertSame(2, $alphaItems);

        // beta يمتلك معرفة بسجل alpha (سجل مرجعي غير محمول) — العلاقة تبقى محصورة
        // بالنطاق: لا يرى بنود alpha أبداً.
        $seenThroughAlphaRecord = TenantContext::run(['tenant_key' => 'beta'], fn () => $this->alpha->items()->count());
        $this->assertSame(0, $seenThroughAlphaRecord);

        $betaItems = TenantContext::run(['tenant_key' => 'beta'], fn () => $this->beta->items()->count());
        $this->assertSame(1, $betaItems);

        // العلاقة العكسية (belongsTo على النموذج المحمول) تعمل داخل سياق صحيح.
        $parentKey = TenantContext::run(['tenant_key' => 'alpha'], function (): ?string {
            return IsoItem::query()->first()?->tenant->key;
        });
        $this->assertSame('alpha', $parentKey);
    }

    // ------------------------------------------------- باب الهروب الصريح

    public function test_bypass_is_explicit_and_logged(): void
    {
        $this->seedTwoTenants();

        Log::spy();

        // داخل runUnscoped فقط يرى المستدعي كل السجلات — وبعد الخروج يعود الإلزام.
        $unscopedCount = TenantContext::runUnscoped(fn (): int => IsoItem::count());
        $this->assertSame(3, $unscopedCount);

        $this->expectException(TenantContextRequiredException::class);
        try {
            IsoItem::count();
        } finally {
            Log::shouldHaveReceived('warning')->once()->withArgs(
                fn (string $message, array $context): bool => $message === 'scc-connector.tenant_scope_bypassed'
                    && ($context['tenant_key'] ?? null) === null,
            );
        }
    }

    public function test_context_run_restores_previous_state(): void
    {
        $inner = TenantContext::run(['tenant_key' => 'alpha'], function (): array {
            $nested = TenantContext::run(['tenant_key' => 'beta'], fn (): string => TenantContext::requireTenantKey());

            return [TenantContext::requireTenantKey(), $nested];
        });

        $this->assertSame(['alpha', 'beta'], $inner);
        $this->assertFalse(TenantContext::active());
    }

    // --------------------------------------------------- Jobs في الطوابير

    public function test_queued_job_carries_context_across_serialization(): void
    {
        $this->seedTwoTenants();

        // الإرسال تحت السياق — اللقطة تُحمل في الحمولة المُسلسلة ذاتها (حدود
        // النقل الحقيقية للطابور).
        $payload = TenantContext::run(['tenant_key' => 'alpha'], fn (): string => serialize(new IsoArchiveItemsJob('nightly')));

        TenantContext::forget();
        $this->assertFalse(TenantContext::active());

        $restored = unserialize($payload);
        $this->assertSame('alpha', TenantContext::tenantKey());
        $this->assertSame('shared_database', TenantContext::strategy());
        $this->assertSame('nightly', $restored->note);

        // التشغيل يكتب أرشيف alpha حصراً — لا صمت ولا مزج بيانات.
        $archived = $restored->handle();
        $this->assertSame(2, $archived);
        $this->assertSame(2, TenantContext::run(['tenant_key' => 'alpha'], fn (): int => IsoArchive::count()));
        $this->assertSame(0, TenantContext::run(['tenant_key' => 'beta'], fn (): int => IsoArchive::count()));

        TenantContext::forget();
    }

    public function test_job_dispatched_without_context_is_rejected(): void
    {
        $this->expectException(TenantContextRequiredException::class);

        // serialize هنا يقلّد لحظة الإرسال إلى الطابور — بلا سياق يرفض.
        serialize(new IsoArchiveItemsJob('no-context'));
    }

    public function test_job_payload_without_snapshot_is_rejected(): void
    {
        // استعادة حقيقية تحاكي الطابور: الكائن يُبنى دون المُنشئ (الخاصية
        // readonly غير مهيأة)، والحمولة منزوعة اللقطة (عبث) — ترفض عند
        // الاستعادة ولا تُنفَّذ ولا تُمَس أي خاصية.
        $job = (new \ReflectionClass(IsoArchiveItemsJob::class))->newInstanceWithoutConstructor();

        $this->expectException(TenantContextRequiredException::class);

        $job->__unserialize(['note' => 'tampered']);
    }

    // ------------------------------------------------------------- Export

    public function test_export_is_scoped_per_tenant(): void
    {
        $this->seedTwoTenants();

        $alphaResult = TenantContext::run(['tenant_key' => 'alpha'], fn (): TenantExportResult => (new IsoItemsExport)->run());
        $this->assertSame('alpha', $alphaResult->tenantKey);
        $this->assertSame(2, $alphaResult->rowCount);
        $this->assertFileExists($alphaResult->path);
        $alphaCsv = (string) file_get_contents($alphaResult->path);
        $this->assertStringContainsString('alpha-order-1', $alphaCsv);
        $this->assertStringNotContainsString('beta-order-1', $alphaCsv);

        $betaResult = TenantContext::run(['tenant_key' => 'beta'], fn (): TenantExportResult => (new IsoItemsExport)->run());
        $this->assertSame('beta', $betaResult->tenantKey);
        $this->assertSame(1, $betaResult->rowCount);
        $betaCsv = (string) file_get_contents($betaResult->path);
        $this->assertStringContainsString('beta-order-1', $betaCsv);
        $this->assertStringNotContainsString('alpha-order', $betaCsv);
    }

    public function test_export_built_without_context_is_rejected(): void
    {
        $this->expectException(TenantContextRequiredException::class);

        new IsoItemsExport;
    }

    // ------------------------------------------------- Resolver (مشترك)

    public function test_shared_strategy_resolves_shared_connection(): void
    {
        $resolver = TenantConnectionResolver::fromArray(['strategy' => 'shared_database', 'shared_connection' => 'mysql_shared']);

        $this->assertSame('mysql_shared', $resolver->resolveConnectionName('alpha'));
        $this->assertSame('shared_database', $resolver->defaultStrategy());
    }
}
