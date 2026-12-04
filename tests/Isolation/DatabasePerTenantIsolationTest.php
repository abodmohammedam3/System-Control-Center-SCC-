<?php

namespace Tests\Isolation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Scc\Connector\Tenancy\TenantConnectionNotFoundException;
use Scc\Connector\Tenancy\TenantConnectionResolver;
use Scc\Connector\Tenancy\TenantContext;
use Scc\Connector\Tenancy\TenantContextRequiredException;
use Tests\Isolation\Fixtures\IsoArchiveItemsJob;
use Tests\Isolation\Fixtures\IsoItem;
use Tests\Isolation\Fixtures\IsoItemsExport;
use Tests\Isolation\Fixtures\IsoTenant;
use Tests\TestCase;

/**
 * عزل قاعدة لكل مستأجر (database_per_tenant) — بند قبول M11: «اختبارات عزل
 * القراءة والكتابة والتعديل والحذف والعلاقات والمهام الخلفية ناجحة في النموذجين».
 * مواصفات البناء §10 (Database per Tenant): «وجود آلية اختيار اتصال حسب التثبيت
 * (Tenant Connection Resolver)، وإنشاء قاعدة مستقلة وتشغيل Migrations عليها في
 * تطبيق Demo، مع اختبار يثبت اختلاف الاتصال لكل عميل». القواعد هنا ملفات SQLite
 * مستقلة حقيقية (فيزيائياً) — الإسناد عبر TenantConnectionResolver والاتصال
 * يفرضه BelongsToTenant من السياق النشط.
 */
final class DatabasePerTenantIsolationTest extends TestCase
{
    private TenantConnectionResolver $resolver;

    private string $tenantsDir;

    private string $alphaConnection = 'tenant_iso_alpha';

    private string $betaConnection = 'tenant_iso_beta';

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::forget();

        // قاعدتان مستقلتان فيزيائياً — تسجيل الاتصالات كما يفعل التطبيق المضيف.
        $this->tenantsDir = storage_path('framework/testing/tenancy-m11');
        File::ensureDirectoryExists($this->tenantsDir);

        foreach (['alpha' => $this->alphaConnection, 'beta' => $this->betaConnection] as $key => $connection) {
            $path = $this->tenantsDir."/{$key}.sqlite";
            touch($path);

            config()->set("database.connections.{$connection}", [
                'driver' => 'sqlite',
                'database' => $path,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ]);
            DB::purge($connection);

            // «إنشاء قاعدة مستقلة وتشغيل Migrations عليها» — لكل مستأجر قاعدة
            // كاملة بمخططها ذاته (نفس جداول النموذجين).
            Schema::connection($connection)->create('iso_items', function ($table): void {
                $table->id();
                $table->string('tenant_id', 100)->index();
                $table->string('name', 150);
                $table->unsignedBigInteger('value')->default(0);
                $table->timestamps();
            });
            Schema::connection($connection)->create('iso_archives', function ($table): void {
                $table->id();
                $table->string('tenant_id', 100)->index();
                $table->string('item_name', 150);
                $table->unsignedBigInteger('item_value')->default(0);
                $table->timestamps();
            });
        }

        $this->resolver = TenantConnectionResolver::fromArray([
            'strategy' => 'database_per_tenant',
            'shared_connection' => '',
            'tenant_connections' => [
                'alpha' => $this->alphaConnection,
                'beta' => $this->betaConnection,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        TenantContext::forget();

        foreach ([$this->alphaConnection, $this->betaConnection] as $connection) {
            Schema::connection($connection)->dropIfExists('iso_archives');
            Schema::connection($connection)->dropIfExists('iso_items');
            DB::purge($connection);
        }

        File::deleteDirectory($this->tenantsDir);

        $exportDir = storage_path('app/scc-exports');
        if (is_dir($exportDir)) {
            foreach (glob($exportDir.'/*.csv') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($exportDir);
        }

        parent::tearDown();
    }

    private function rawCount(string $connection, string $table = 'iso_items'): int
    {
        return (int) DB::connection($connection)->table($table)->count();
    }

    // ----------------------------------------------------------- Resolver

    public function test_resolver_resolves_distinct_connection_per_customer(): void
    {
        // بند الموصّفات الصريح: «اختبار يثبت اختلاف الاتصال لكل عميل».
        $alpha = $this->resolver->resolveConnectionName('alpha');
        $beta = $this->resolver->resolveConnectionName('beta');

        $this->assertSame($this->alphaConnection, $alpha);
        $this->assertSame($this->betaConnection, $beta);
        $this->assertNotSame($alpha, $beta);
        $this->assertSame('database_per_tenant', $this->resolver->defaultStrategy());
    }

    public function test_unknown_tenant_fails_closed_without_silent_fallback(): void
    {
        $this->expectException(TenantConnectionNotFoundException::class);
        $this->expectExceptionMessage('gamma');

        $this->resolver->resolveConnectionName('gamma');
    }

    public function test_invalid_strategy_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->resolver->resolveConnectionName('alpha', 'shared_databases');
    }

    public function test_activate_for_binds_full_context(): void
    {
        $this->resolver->activateFor('beta');

        $this->assertTrue(TenantContext::active());
        $this->assertSame('beta', TenantContext::tenantKey());
        $this->assertSame('database_per_tenant', TenantContext::strategy());
        $this->assertSame($this->betaConnection, TenantContext::connection());
    }

    // ------------------------------------- الفصل الفيزيائي والمصفوفة الكاملة

    public function test_full_isolation_matrix_on_separate_databases(): void
    {
        // الكتابة — كل كتابة تهبط لقاعدة مستأجرها المستقلة آلياً (الاتصال من السياق).
        $this->resolver->activateFor('alpha');
        IsoItem::query()->create(['name' => 'alpha-item-1', 'value' => 10]);
        IsoItem::query()->create(['name' => 'alpha-item-2', 'value' => 20]);
        $this->assertSame(2, $this->rawCount($this->alphaConnection));
        $this->assertSame(0, $this->rawCount($this->betaConnection));

        $this->resolver->activateFor('beta');
        IsoItem::query()->create(['name' => 'beta-item-1', 'value' => 30]);
        $this->assertSame(1, $this->rawCount($this->betaConnection));

        // القراءة — beta يرى بنوده حصراً، وبيانات alpha غير موجودة في عالمه.
        // (بما أن كل قاعدة تملك فضاء معرفات مستقلاً — الاستهداف بالاسم الفريد
        // هو البرهان الصحيح، وتصادم المعرّفات بين القواعد أمر طبيعي متوقع.)
        $this->assertSame(1, IsoItem::count());
        $this->assertNull(IsoItem::query()->where('name', 'alpha-item-1')->first());

        // التعديل — استهداف سجل alpha من قاعدة beta لا يطابق شيئاً في عالمه.
        $affected = IsoItem::query()->where('name', 'alpha-item-1')->update(['value' => 777]);
        $this->assertSame(0, $affected);
        $this->assertSame(10, (int) DB::connection($this->alphaConnection)->table('iso_items')->where('name', 'alpha-item-1')->value('value'));

        // الحذف — بنفس الصرامة.
        $deleted = IsoItem::query()->where('name', 'alpha-item-1')->delete();
        $this->assertSame(0, $deleted);
        $this->assertSame(2, $this->rawCount($this->alphaConnection));

        // alpha يعدّل ويحذف سجله — يعمل على قاعدته فقط، وسجل beta لا يُمَس.
        TenantContext::forget();
        $this->resolver->activateFor('alpha');
        $this->assertSame(1, IsoItem::query()->where('name', 'alpha-item-1')->update(['value' => 111]));
        $this->assertSame(111, (int) DB::connection($this->alphaConnection)->table('iso_items')->where('name', 'alpha-item-1')->value('value'));

        $this->assertSame(0, IsoItem::query()->where('name', 'beta-item-1')->delete());
        $this->assertSame(1, $this->rawCount($this->betaConnection));
        $this->assertSame(1, IsoItem::query()->where('name', 'alpha-item-1')->delete());
        $this->assertSame(1, $this->rawCount($this->alphaConnection));

        // العلاقات — سجل المستأجر المرجعي داخل قاعدة alpha يعرض بنوده حصراً عبر
        // hasMany على النموذج المحمول (اتصال alpha من السياق — لا قاعدة أخرى).
        Schema::connection($this->alphaConnection)->create('iso_tenants', function ($table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('name', 150);
            $table->timestamps();
        });
        DB::connection($this->alphaConnection)->table('iso_tenants')->insert([
            'key' => 'alpha', 'name' => 'Alpha Trading LLC', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $registry = (new IsoTenant)->setConnection($this->alphaConnection)->newQuery()->where('key', 'alpha')->first();
        $this->assertNotNull($registry);
        $this->assertSame(1, $registry->items()->count());
        $this->assertSame('alpha-item-2', $registry->items()->first()?->name);
    }

    public function test_model_without_context_is_rejected_even_on_mapped_tenant(): void
    {
        // الاتصال معيّن في الخريطة لكن الاستعلام بلا سياق يرفض — «لا يُنفَّذ أي
        // استعلام بدون سياق عميل محدد».
        $this->expectException(TenantContextRequiredException::class);

        IsoItem::count();
    }

    public function test_connection_is_enforced_by_context(): void
    {
        $this->resolver->activateFor('alpha');
        $this->assertSame($this->alphaConnection, (new IsoItem)->getConnectionName());

        TenantContext::forget();
        $this->assertNull((new IsoItem)->getConnectionName());
    }

    // ------------------------------------------- Jobs على قاعدة المستأجر

    public function test_job_carries_connection_and_writes_to_tenant_database_only(): void
    {
        $this->resolver->activateFor('alpha');
        IsoItem::query()->create(['name' => 'alpha-item-1', 'value' => 10]);
        IsoItem::query()->create(['name' => 'alpha-item-2', 'value' => 20]);

        $payload = TenantContext::run(['tenant_key' => 'alpha', 'strategy' => 'database_per_tenant', 'connection' => $this->alphaConnection],
            fn (): string => serialize(new IsoArchiveItemsJob('per-tenant')));

        TenantContext::forget();
        $restored = unserialize($payload);
        $this->assertSame($this->alphaConnection, TenantContext::connection());
        $this->assertSame('alpha', TenantContext::tenantKey());

        $archived = $restored->handle();
        $this->assertSame(2, $archived);

        // الأرشيف كله في قاعدة alpha — وقاعدة beta نظيفة تماماً (فيزيائياً).
        $this->assertSame(2, $this->rawCount($this->alphaConnection, 'iso_archives'));
        $this->assertSame(0, $this->rawCount($this->betaConnection, 'iso_archives'));
    }

    // ------------------------------------------ Export على قاعدة المستأجر

    public function test_export_reads_from_tenant_database_only(): void
    {
        $this->resolver->activateFor('alpha');
        IsoItem::query()->create(['name' => 'alpha-item-1', 'value' => 10]);

        $this->resolver->activateFor('beta');
        IsoItem::query()->create(['name' => 'beta-item-1', 'value' => 30]);

        // التصدير تحت سياق alpha — يقرأ من قاعدة alpha فقط عبر الاتصال المشتق.
        $this->resolver->activateFor('alpha');
        $result = (new IsoItemsExport)->run();

        $this->assertSame('alpha', $result->tenantKey);
        $this->assertSame($this->alphaConnection, $result->connection);
        $this->assertSame(1, $result->rowCount);

        $csv = (string) file_get_contents($result->path);
        $this->assertStringContainsString('alpha-item-1', $csv);
        $this->assertStringNotContainsString('beta-item-1', $csv);

        @unlink($result->path);
    }
}
