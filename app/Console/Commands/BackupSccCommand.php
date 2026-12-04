<?php

namespace App\Console\Commands;

use const JSON_UNESCAPED_UNICODE;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

use function array_keys;
use function array_map;
use function array_sum;
use function count;
use function hash;
use function json_encode;
use function mb_substr;
use function now;
use function sprintf;

/**
 * scc:backup — نسخة احتياطية منطقية لقاعدة SCC (خطة التنفيذ §M12؛ §11 Backup).
 *
 * التصميم (SCC-ADR-027):
 * - تفريغ منطقي JSONL لكل جدول (محرك-محايد: يعمل على SQLite وMySQL بنفس الكود)
 *   بدل النسخ الخام للملف — يعمل حتى مع :memory: في الاختبارات ومحصّن ضد قفل قاعدة حية.
 * - manifest.json يوثق: الوقت، البيئة، الجداول وعدد الصفوف، بصمة sha256 لكل ملف،
 *   وبصمة APP_KEY (hash لا المفتاح) — لأن أعمدة التشفير (مفاتيح التوقيع) تُفك
 *   بـ APP_KEY نفسه: نسخة القاعدة دون APP_KEY لا تكفي لاستعادة قدرة التوقيع.
 * - الجداول التشغيلية العابرة (cache/sessions/jobs/migrations) مستثناة — يستعاد
 *   المخطط من Migrations الحالية عند الاستعادة (migrate:fresh) ثم تُملأ البيانات.
 * - سياسة الاحتفاظ: حذف النسخ الأقدم من آخر N نسخة (افتراضي 30).
 * - الأوامر CLI فقط — لا مسار HTTP ولا صلاحية واجهة: النسخ الاحتياطي عملية تشغيل.
 */
final class BackupSccCommand extends Command
{
    protected $signature = 'scc:backup
        {--keep= : عدد النسخ التي تُحتفظ بها (افتراضي من الإعداد scc.backup.keep)}
        {--disk= : قرص التخزين (افتراضي من الإعداد scc.backup.disk)}
        {--path= : بادئة المسار تحت القرص (افتراضي من الإعداد scc.backup.path)}';

    protected $description = 'إنشاء نسخة احتياطية منطقية كاملة لقاعدة SCC مع manifest وسياسة احتفاظ';

    public function handle(): int
    {
        $disk = $this->option('disk') ?: (string) config('scc.backup.disk', 'local');
        $root = rtrim((string) ($this->option('path') ?: config('scc.backup.path', 'backups')), '/');
        $keep = (int) ($this->option('keep') ?: config('scc.backup.keep', 30));
        $exclude = (array) config('scc.backup.exclude_tables', []);

        $store = Storage::disk($disk);
        // اللاحقة 4 أرقام من الميكروثانية — ترتيب زمني صارم حتى للنسخ المتتالية
        // في الثانية نفسها (اللاحقة العشوائية تكسر ترتيب الاحتفاظ الزمني)
        $runId = now()->utc()->format('Ymd-His').'-'.mb_substr(now()->format('u'), 0, 4);
        $dir = $root.'/'.$runId;

        /** @var array<string, int> $tableCounts */
        $tableCounts = [];
        /** @var array<string, array{sha256: string, size: int, rows: int}> $files */
        $files = [];

        $tables = array_map(
            static fn (array $table): string => (string) $table['name'],
            Schema::getTables(),
        );
        sort($tables);

        foreach ($tables as $table) {
            if (in_array($table, $exclude, true)) {
                continue;
            }

            $columns = Schema::getColumnListing($table);
            $file = $dir.'/'.$table.'.jsonl';
            $rows = 0;
            $first = true;

            // كتابة متدفقة: chunkById على id إن وُجد وإلا lazy() مرتبة بالعمود الأول —
            // لا تحميل كامل للجدول بالذاكرة
            $stream = in_array('id', $columns, true)
                ? DB::table($table)->lazyById(500)
                : DB::table($table)->orderBy($columns[0] ?? 'id')->lazy(500);

            foreach ($stream as $row) {
                $row = (array) $row;

                if ($first) {
                    $header = json_encode(
                        ['columns' => array_keys($row)],
                        JSON_UNESCAPED_UNICODE,
                    );
                    $store->put($file, $header."\n");
                    $first = false;
                }

                $line = json_encode(['row' => $row], JSON_UNESCAPED_UNICODE);
                $store->append($file, $line === false ? '{}' : $line);
                $rows++;
            }

            // جدول فارغ بلا صفوف: اكتب ملفاً بالأعمدة ليوثق وجوده في المخطط
            if ($first) {
                $header = json_encode(['columns' => Schema::getColumnListing($table)], JSON_UNESCAPED_UNICODE);
                $store->put($file, $header."\n");
            }

            $tableCounts[$table] = $rows;
            $files[$table.'.jsonl'] = $this->fileEvidence($store, $file, $rows);
        }

        $manifest = [
            'backup_schema' => 1,
            'run_id' => $runId,
            'created_at_utc' => now()->utc()->toIso8601String(),
            'app_env' => (string) config('app.env'),
            'laravel_version' => (string) app()->version(),
            'db_connection' => (string) config('database.default'),
            'db_driver' => (string) DB::connection()->getDriverName(),
            'tables' => $tableCounts,
            'total_rows' => array_sum($tableCounts),
            'files' => $files,
            // بصمة APP_KEY (sha256 hex للمفتاح المفكوك) — لا المفتاح نفسه أبداً.
            // الاستعادة ترفض اختلافاً: أعمدة encrypted (مفاتيح التوقيع) تفك بـ APP_KEY.
            'app_key_fingerprint' => $this->appKeyFingerprint(),
        ];

        $store->put($dir.'/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $pruned = $this->pruneOldBackups($store, $root, $keep, $runId);

        $this->info(sprintf(
            'Backup completed: %s (tables: %d, rows: %d, size: %s%s)',
            $dir,
            count($tableCounts),
            $manifest['total_rows'],
            $this->humanSize(array_sum(array_map(static fn (array $f): int => $f['size'], $files))),
            $pruned > 0 ? sprintf(', pruned: %d', $pruned) : '',
        ));

        foreach ($tableCounts as $table => $rows) {
            $this->line(sprintf('  %-34s %d rows', $table, $rows));
        }

        return self::SUCCESS;
    }

    /** بصمة sha256 لقيمة APP_KEY المفكوكة من صيغة base64:... */
    private function appKeyFingerprint(): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            // بلا APP_KEY لا يمكن الاستعادة أصلاً (فك التشفير) — بصمة صريحة للفراغ
            return 'empty';
        }

        $raw = str_starts_with($key, 'base64:') ? base64_decode(mb_substr($key, 7), true) : $key;

        return hash('sha256', (string) $raw);
    }

    /** @return array{sha256: string, size: int, rows: int} */
    private function fileEvidence($store, string $path, int $rows): array
    {
        // مسار محلي إن توفر: hash_file دون تحميل الملف بالذاكرة
        $localPath = method_exists($store, 'path') ? $store->path($path) : null;

        if ($localPath !== null && is_file($localPath)) {
            return ['sha256' => hash_file('sha256', $localPath), 'size' => (int) filesize($localPath), 'rows' => $rows];
        }

        $content = (string) $store->get($path);

        return ['sha256' => hash('sha256', $content), 'size' => mb_strlen($content), 'rows' => $rows];
    }

    /** الاحتفاظ بآخر N نسخة حسب اسم المجلد (بادئة زمنية قابلة للترتيب) — حذف الأقدم */
    private function pruneOldBackups($store, string $root, int $keep, string $currentRunId): int
    {
        if ($keep <= 0) {
            return 0;
        }

        $dirs = [];

        // النمط يطابق أسماء النسخ التي يولّدها هذا الأمر حصراً (بادئة زمنية + لاحقة hex)
        foreach ($store->directories($root) as $dir) {
            $name = basename($dir);
            if (preg_match('/^\d{8}-\d{6}-\d{4}$/', $name) === 1) {
                $dirs[] = $name;
            }
        }

        sort($dirs);

        $pruned = 0;
        $stale = array_slice($dirs, 0, max(0, count($dirs) - $keep));

        foreach ($stale as $name) {
            if ($name !== $currentRunId) {
                $store->deleteDirectory($root.'/'.$name);
                $pruned++;
            }
        }

        return $pruned;
    }

    private function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        return sprintf('%.1f KB', $bytes / 1024);
    }
}
