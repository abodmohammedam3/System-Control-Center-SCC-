<?php

namespace Tests\Feature\Ops;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Models\License;
use App\Modules\Products\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

use function sort;

/**
 * M12 — النسخ الاحتياطي والاستعادة (خطة التنفيذ §M12؛ §11 Backup؛ معيار القبول
 * النهائي 18: «نسخ احتياطي واستعادة مجربة»).
 *
 * الإثبات الآلي لـ SCC-ADR-027:
 * - دورة كاملة: نسخة → عبث بالبيانات الحية → استعادة → تطابق المحتوى والمعرفات.
 * - فشل مغلق: عبث بالنسخة يوقف الاستعادة قبل أي تعديل (البيانات الحية سليمة).
 * - فشل مغلق: اختلاف بصمة APP_KEY يوقف الاستعادة (مفاتيح التوقيع مشفرة بها).
 * - سياسة الاحتفاظ: النسخ الأقدم من آخر N تُحذف.
 */
final class BackupRestoreTest extends TestCase
{
    #[Test]
    public function backup_then_restore_roundtrip_restores_exact_data(): void
    {
        Storage::fake('local');

        // بيانات تمثيلية تغطي نطاقات متعددة + بيانات حساسة مشفرة (ترخيص موقّع)
        $customer = Customer::factory()->create(['name' => 'شركة النسخة الاحتياطية']);
        $product = Product::factory()->create(['name' => 'منتج الاستعادة']);
        $installation = Installation::factory()->active()->create([
            'customer_id' => $customer->id,
            'product_id' => $product->id,
        ]);
        InstallationCredential::factory()->create(['installation_id' => $installation->id]);
        License::factory()->active()->create(['installation_id' => $installation->id]);
        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'user',
            'action' => 'backup.restore.proof',
            'entity_type' => 'customer',
            'entity_id' => (string) $customer->id,
        ]);

        $before = $this->snapshot();

        $exit = Artisan::call('scc:backup', ['--keep' => '3']);
        $this->assertSame(0, $exit);
        $runId = $this->lastBackupRunId();

        $manifest = $this->manifest($runId);

        // manifest موثق: بصمة APP_KEY بـ sha256 (64 hex) — لا المفتاح نفسه
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $manifest['app_key_fingerprint']);
        $this->assertSame($this->appKeyFingerprint(), $manifest['app_key_fingerprint']);
        $this->assertNotEmpty($manifest['files']);
        foreach ($manifest['files'] as $file) {
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $file['sha256']);
        }

        // الجداول العابرة مستثناة (تُبنى من المخطط عند الاستعادة — ADR-027)
        $this->assertArrayNotHasKey('migrations', $manifest['tables']);
        $this->assertArrayNotHasKey('cache', $manifest['tables']);
        $this->assertArrayNotHasKey('sessions', $manifest['tables']);

        // ─── عبث بالبيانات الحية بعد النسخة ──────────────────────────────
        $customer->update(['name' => 'اسم معدل بعد النسخة']);
        License::query()->delete();
        InstallationCredential::query()->delete();
        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'after.backup.noise',
        ]);
        Customer::factory()->create(['name' => 'عميل زائد بعد النسخة']);

        $this->assertNotSame($before['customers'], (int) DB::table('customers')->count());

        // ─── الاستعادة تعيد الحالة الأصلية بالضبط ────────────────────────
        $exit = Artisan::call('scc:restore', ['backup' => $runId]);
        $this->assertSame(0, $exit);

        $after = $this->snapshot();
        $this->assertSame($before['counts'], $after['counts']);
        $this->assertSame('شركة النسخة الاحتياطية', Customer::query()->findOrFail($customer->id)->name);
        $this->assertSame(1, License::query()->where('installation_id', (string) $installation->id)->count());
        $this->assertSame(1, InstallationCredential::query()->where('installation_id', (string) $installation->id)->count());
        $this->assertNotNull(AuditLog::query()->where('action', 'backup.restore.proof')->first());
        $this->assertNull(AuditLog::query()->where('action', 'after.backup.noise')->first());
        $this->assertNull(Customer::query()->where('name', 'عميل زائد بعد النسخة')->first());

        // المعرفات محفوظة — الترخيص الموقّع لا يفقد مرجعه
        $this->assertDatabaseHas('licenses', ['id' => $before['license_id']]);
    }

    #[Test]
    public function restore_rejects_tampered_backup_without_touching_live_data(): void
    {
        Storage::fake('local');

        $customer = Customer::factory()->create(['name' => 'بيانات حية قبل محاولة الاستعادة']);

        Artisan::call('scc:backup');
        $runId = $this->lastBackupRunId();

        // عبث بمحتوى ملف داخل النسخة (بعد كتابة manifest توقّع sha256 الأصل)
        $path = 'backups/'.$runId.'/customers.jsonl';
        $tampered = str_replace('بيانات حية', 'محتوى معدّل', (string) Storage::disk('local')->get($path));
        Storage::disk('local')->put($path, $tampered);

        $exit = Artisan::call('scc:restore', ['backup' => $runId]);
        $output = Artisan::output();

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('integrity check FAILED', $output);
        $this->assertStringContainsString('customers.jsonl (checksum mismatch)', $output);

        // الاستعادة أوقفت قبل migrate:fresh — البيانات الحية لم تُمس
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'بيانات حية قبل محاولة الاستعادة']);
    }

    #[Test]
    public function restore_rejects_app_key_mismatch_without_bypass(): void
    {
        Storage::fake('local');

        Customer::factory()->create();

        Artisan::call('scc:backup');
        $runId = $this->lastBackupRunId();

        // APP_KEY مختلف تماماً — أعمدة encrypted (مفاتيح التوقيع) لن تفك
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $exit = Artisan::call('scc:restore', ['backup' => $runId]);
        $output = Artisan::output();

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('APP_KEY fingerprint mismatch', $output);
        $this->assertStringContainsString('fail-closed', $output);

        // البيانات الحية سليمة — لا migrate:fresh صامت
        $this->assertSame(1, DB::table('customers')->count());
    }

    #[Test]
    public function retention_policy_prunes_backups_beyond_keep(): void
    {
        Storage::fake('local');

        // نسخ قديمة اسمها بادئة زمنية أقدم — نمط أسماء النسخ نفسه
        foreach (['20250101-000000-0001', '20250201-000000-0002', '20250301-000000-0003'] as $stale) {
            Storage::disk('local')->put('backups/'.$stale.'/manifest.json', '{}');
        }

        $this->assertSame(0, Artisan::call('scc:backup', ['--keep' => '2']));
        $this->assertSame(0, Artisan::call('scc:backup', ['--keep' => '2']));
        $this->assertSame(0, Artisan::call('scc:backup', ['--keep' => '2']));

        $dirs = $this->backupDirs();

        // آخر نسختين فقط تُبقيان: القديمة الثلاثة (أقدم من الرقابة) تُحذف
        $this->assertNotContains('20250101-000000-0001', $dirs);
        $this->assertNotContains('20250201-000000-0002', $dirs);
        $this->assertNotContains('20250301-000000-0003', $dirs);
        $this->assertSame(2, count($dirs));
    }

    // ─── أدوات ───────────────────────────────────────────────────────────────

    /** عدّ كل الجداول المشمولة لحظة الالتقاط + معرف الترخيص */
    private function snapshot(): array
    {
        $excluded = (array) config('scc.backup.exclude_tables');
        $counts = [];

        foreach (Schema::getTables() as $table) {
            $name = (string) $table['name'];

            if (in_array($name, $excluded, true)) {
                continue;
            }

            $counts[$name] = (int) DB::table($name)->count();
        }

        return [
            'counts' => $counts,
            'customers' => (int) DB::table('customers')->count(),
            'license_id' => License::query()->value('id'),
        ];
    }

    /** آخر معرف نسخة من قائمة مجلدات backups (بادئة زمنية قابلة للترتيب) */
    private function lastBackupRunId(): string
    {
        $dirs = $this->backupDirs();
        sort($dirs);

        return (string) end($dirs);
    }

    /** @return list<string> */
    private function backupDirs(): array
    {
        return array_values(array_map(
            static fn (string $dir): string => basename($dir),
            Storage::disk('local')->directories('backups'),
        ));
    }

    /** @return array<string, mixed> */
    private function manifest(string $runId): array
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) Storage::disk('local')->get('backups/'.$runId.'/manifest.json'), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function appKeyFingerprint(): string
    {
        $key = (string) config('app.key');
        $raw = str_starts_with($key, 'base64:') ? base64_decode(mb_substr($key, 7), true) : $key;

        return hash('sha256', (string) $raw);
    }
}
