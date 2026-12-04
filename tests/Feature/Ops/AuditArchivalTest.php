<?php

namespace Tests\Feature\Ops;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

use function json_decode;

/**
 * M12 — أرشفة سجل التدقيق (خطة التنفيذ §M12؛ RUNBOOK §5: القرار المؤجل من M1 —
 * لما هو Append-only فلا حذف إداري: تصدير مشفَّر ثم إزالة من قاعدة التشغيل).
 *
 * SCC-ADR-027:
 * - الصفوف الأقدم من الاحتفاظ تصدر إلى ملفات مشفرة بـ APP_KEY ثم تُزال عبر طبقة
 *   DB حصراً (حارس append-only للنموذج يبقى كما هو على المسارات التطبيقية).
 * - الصفوف الجديدة لا تُمس إطلاقاً (شرط occurred_at يعاد فحصه في كل حزمة حذف).
 * - dry-run: جرد فقط دون كتابة أو حذف.
 */
final class AuditArchivalTest extends TestCase
{
    #[Test]
    public function archive_exports_encrypted_then_removes_only_eligible_rows(): void
    {
        Storage::fake('local');

        // ثلاثة صفوف أقدم من الاحتفاظ (5 سنوات افتراضياً) وصفَين حديثان
        $oldActions = ['legacy.iam.login', 'legacy.customers.created', 'legacy.billing.invoice_voided'];

        foreach ($oldActions as $index => $action) {
            AuditLog::query()->create([
                'occurred_at' => now()->subYears(6)->subDays($index),
                'actor_type' => 'system',
                'action' => $action,
                'context' => ['legacy' => true, 'row' => $index],
            ]);
        }

        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'user',
            'action' => 'recent.audit.row.one',
        ]);
        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'user',
            'action' => 'recent.audit.row.two',
        ]);

        $this->assertSame(5, AuditLog::query()->count());

        $exit = Artisan::call('scc:audit:archive');
        $this->assertSame(Command::SUCCESS, $exit);

        // الإزالة من قاعدة التشغيل: الحديثان فقط يبقيان
        $this->assertSame(2, AuditLog::query()->count());
        $this->assertNull(AuditLog::query()->where('action', 'legacy.iam.login')->first());
        $this->assertNotNull(AuditLog::query()->where('action', 'recent.audit.row.one')->first());
        $this->assertNotNull(AuditLog::query()->where('action', 'recent.audit.row.two')->first());

        // ─── الأرشيف مشفر ويحمل الصفوف المؤرشفة بدقة ────────────────────
        $dirs = Storage::disk('local')->directories('backups/audit-archives');
        $this->assertSame(1, count($dirs));
        $dir = $dirs[0];

        $manifest = json_decode((string) Storage::disk('local')->get($dir.'/manifest.json'), true);
        $this->assertIsArray($manifest);
        $this->assertSame(3, $manifest['total_rows']);
        $this->assertNotEmpty($manifest['chunks']);
        $this->assertTrue($manifest['app_key_required']);

        $decodedRows = [];

        foreach ($manifest['chunks'] as $file => $evidence) {
            $ciphertext = (string) Storage::disk('local')->get($dir.'/'.$file);

            // التشفير فعلي: الملف الخام لا يحتوي نصاً مكشوفاً لأي إجراء مؤرشف
            foreach ($oldActions as $action) {
                $this->assertStringNotContainsString($action, $ciphertext);
            }

            // sha256 في manifest يطابق الملف — تحقق سلامة الأرشيف
            $this->assertSame($evidence['sha256'], hash('sha256', $ciphertext));

            /** @var list<array<string, mixed>> $rows */
            $rows = json_decode(Crypt::decryptString($ciphertext), true);
            $this->assertIsArray($rows);
            foreach ($rows as $row) {
                $decodedRows[] = $row['action'];
            }
        }

        $this->assertEqualsCanonicalizing($oldActions, $decodedRows);

        // الصفوف المؤرشفة تحمل سياقها الكامل (قيم JSON) بعد فك التشفير
        $this->assertCount(3, $decodedRows);
    }

    #[Test]
    public function dry_run_reports_without_writing_or_deleting(): void
    {
        Storage::fake('local');

        AuditLog::query()->create([
            'occurred_at' => now()->subYears(6),
            'actor_type' => 'system',
            'action' => 'legacy.dry.run.probe',
        ]);

        $exit = Artisan::call('scc:audit:archive', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('Dry-run', $output);

        // لا حذف ولا كتابة
        $this->assertSame(1, AuditLog::query()->count());
        $this->assertSame([], Storage::disk('local')->directories('backups/audit-archives'));
    }

    #[Test]
    public function older_than_option_controls_the_cutoff(): void
    {
        Storage::fake('local');

        AuditLog::query()->create([
            'occurred_at' => now()->subDays(10),
            'actor_type' => 'system',
            'action' => 'ten.days.old.row',
        ]);
        AuditLog::query()->create([
            'occurred_at' => now()->subDays(2),
            'actor_type' => 'system',
            'action' => 'two.days.old.row',
        ]);

        $this->assertSame(Command::SUCCESS, Artisan::call('scc:audit:archive', ['--older-than' => '7d']));

        $this->assertSame(1, AuditLog::query()->count());
        $this->assertNotNull(AuditLog::query()->where('action', 'two.days.old.row')->first());
        $this->assertNull(AuditLog::query()->where('action', 'ten.days.old.row')->first());
    }
}
