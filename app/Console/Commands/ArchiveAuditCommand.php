<?php

namespace App\Console\Commands;

use const JSON_UNESCAPED_UNICODE;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

use function bin2hex;
use function count;
use function hash;
use function json_encode;
use function now;
use function random_bytes;
use function sprintf;

/**
 * scc:audit:archive — أرشفة سجل التدقيق الأقدم من مدة الاحتفاظ (خطة التنفيذ §M12
 * وقرار RUNBOOK §5 المؤجل إلى M12).
 *
 * القرار (SCC-ADR-027) لجدول Append-only:
 * - لا «حذف» في المعنى الإداري: تُصدَّر الصفوف المؤهلة أولاً إلى أرشيف **مشفَّر**
 *   (Crypt::encryptString بـ APP_KEY — تشفير في السكون)، ثم تُحذف من قاعدة التشغيل
 *   عبر طبقة DB::table حصراً (حارس النموذج append-only يمنع الحذف عبر Eloquent —
 *   وهذا هو المسار الوحيد المصرّح به، موثق بـ ADR ويُنفَّذ CLI فقط).
 * - فشل مغلق: إذا لم تتطابق أعداد التصدير مع الفحص الابتدائي لا يُحذف شيء.
 * - الفتح لاحقاً: `Crypt::decryptString(file_get_contents(chunk))` بـ APP_KEY نفسه
 *   — توثيق الإجراء في RUNBOOK §8.
 */
final class ArchiveAuditCommand extends Command
{
    protected $signature = 'scc:audit:archive
        {--older-than= : مدة الاحتفاظ 5y/12m/30d أو تاريخ ISO (افتراضي من الإعداد scc.audit.retention_years)}
        {--chunk=1000 : عدد الصفوف لكل ملف أرشيف مشفَّر}
        {--dry-run : جرد فقط دون كتابة أو حذف}
        {--disk= : قرص التخزين (افتراضي من الإعداد scc.backup.disk)}
        {--path= : بادئة المسار (افتراضي من الإعداد scc.backup.audit_archive_path)}';

    protected $description = 'أرشفة صفوف audit_logs الأقدم من مدة الاحتفاظ إلى ملفات مشفرة ثم إزالتها من قاعدة التشغيل';

    public function handle(): int
    {
        $cutoff = $this->resolveCutoff((string) $this->option('older-than'));

        if ($cutoff === null) {
            $this->error('Invalid --older-than value. Use 5y / 12m / 30d or an ISO date.');

            return self::FAILURE;
        }

        $eligible = AuditLog::query()->where('occurred_at', '<', $cutoff)->count();

        if ($this->option('dry-run')) {
            $this->info(sprintf(
                'Dry-run: %d audit rows older than %s would be archived (retention cutoff).',
                $eligible,
                $cutoff->toDateTimeString(),
            ));

            return self::SUCCESS;
        }

        if ($eligible === 0) {
            $this->info('No audit rows older than the retention cutoff — nothing to archive.');

            return self::SUCCESS;
        }

        $disk = $this->option('disk') ?: (string) config('scc.backup.disk', 'local');
        $root = rtrim((string) ($this->option('path') ?: config('scc.backup.audit_archive_path', 'backups/audit-archives')), '/');
        $chunkSize = max(100, (int) $this->option('chunk'));

        $store = Storage::disk($disk);
        $runId = now()->utc()->format('Ymd-His').'-'.bin2hex(random_bytes(2));
        $dir = $root.'/'.$runId;

        /** @var array<string, array{sha256: string, rows: int, first_id: int, last_id: int}> $chunks */
        $chunks = [];
        $archived = 0;
        $chunkIndex = 0;
        $buffer = [];

        // التصدير قبل أي حذف — chunkById يجمع الصفوف المؤهلة مع إعادة فحص occurred_at
        // داخل الاستعلام نفسه، فلا يشمل صفوفاً جديدة دخل بعد الفحص الابتدائي.
        $flush = function () use (&$buffer, &$chunkIndex, &$archived, $store, $dir, &$chunks): void {
            if ($buffer === []) {
                return;
            }

            $payload = json_encode($buffer, JSON_UNESCAPED_UNICODE);
            $ciphertext = Crypt::encryptString($payload === false ? '[]' : $payload);
            $file = sprintf('chunk-%04d.enc', $chunkIndex);
            $store->put($dir.'/'.$file, $ciphertext);

            $chunks[$file] = [
                'sha256' => hash('sha256', $ciphertext),
                'rows' => count($buffer),
                'first_id' => $buffer[0]['id'],
                'last_id' => $buffer[count($buffer) - 1]['id'],
            ];

            $archived += count($buffer);
            $chunkIndex++;
            $buffer = [];
        };

        AuditLog::query()
            ->where('occurred_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById((int) $chunkSize, function ($rows) use (&$buffer, $flush, $chunkSize): void {
                foreach ($rows as $row) {
                    $buffer[] = $row->getAttributes();
                }

                if (count($buffer) >= $chunkSize) {
                    $flush();
                }
            });

        $flush();

        // فشل مغلق: أعداد الأرشيف يجب أن تطابق الفحص الابتدائي وإلا لا حذف إطلاقاً
        if ($archived !== $eligible) {
            $this->error(sprintf(
                'Archived %d rows but expected %d — archive kept at %s, NOTHING was deleted (fail-closed).',
                $archived,
                $eligible,
                $dir,
            ));

            return self::FAILURE;
        }

        // manifest الأرشيف — مشابه لـ scc:backup: بصمات الملفات والنطاقات
        $manifest = [
            'archive_schema' => 1,
            'run_id' => $runId,
            'created_at_utc' => now()->utc()->toIso8601String(),
            'cutoff' => $cutoff->toIso8601String(),
            'total_rows' => $archived,
            'chunks' => $chunks,
            'app_key_required' => true,
        ];

        $store->put($dir.'/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        // الإزالة من قاعدة التشغيل — عبر DB::table حصراً (حارس append-only للنموذج
        // يمنع الحذف عبر Eloquent؛ هذا هو المسار الوحيد المصرّح به في SCC-ADR-027).
        // شرط occurred_at يعاد فحصه في كل حزمة: صف دخل أثناء الأرشفة لا يُمس.
        $deleted = 0;

        while (true) {
            $affected = DB::table('audit_logs')
                ->where('occurred_at', '<', $cutoff)
                ->limit($chunkSize)
                ->delete();

            $deleted += $affected;

            if ($affected < $chunkSize) {
                break;
            }
        }

        if ($deleted !== $archived) {
            $this->error(sprintf(
                'Deleted %d rows but archived %d — discrepancy! Archive retained at %s.',
                $deleted,
                $archived,
                $dir,
            ));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Audit archive completed: %s (rows: %d, chunks: %d, encrypted with APP_KEY) — DB rows removed.',
            $dir,
            $archived,
            count($chunks),
        ));

        return self::SUCCESS;
    }

    /** 5y/12m/30d أو تاريخ ISO — يحدد حد الاحتفاظ الزمني */
    private function resolveCutoff(string $olderThan): ?Carbon
    {
        if ($olderThan === '') {
            $years = (int) config('scc.audit.retention_years', 5);

            return now()->subYears($years);
        }

        if (preg_match('/^(\d+)([ymd])$/i', $olderThan, $m) === 1) {
            $value = (int) $m[1];

            return match (mb_strtolower($m[2])) {
                'y' => now()->subYears($value),
                'm' => now()->subMonths($value),
                'd' => now()->subDays($value),
                default => null,
            };
        }

        try {
            return Carbon::parse($olderThan);
        } catch (\Throwable) {
            return null;
        }
    }
}
