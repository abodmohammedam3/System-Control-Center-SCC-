<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

use function array_sum;
use function count;
use function explode;
use function hash;
use function hash_equals;
use function json_decode;
use function mb_substr;
use function sprintf;
use function trim;

/**
 * scc:restore — استعادة نسخة احتياطية scc:backup (خطة التنفيذ §M12: «استعادة نسخة
 * احتياطية مجربة» — هذه هي العملية المُختبرة آلياً في tests/Feature/Ops).
 *
 * تسلسل مغلق فشلاً (fail-closed):
 * 1. التحقق من sha256 لكل ملف في manifest قبل أي كتابة — أي عبث يوقف العملية فوراً
 *    فتبقى البيانات الحية سليمة.
 * 2. التحقق من بصمة APP_KEY — اختلاف يوقف العملية بلا بديل صامت: أعمدة التشفير
 *    (مفاتيح توقيع التراخيص) تفك بـ APP_KEY نفسه، والاستعادة بمفتاح آخر تفسدها
 *    بصمت. الإجراء: أعد ضبط APP_KEY إلى قيمة النسخة ثم أعد المحاولة.
 * 3. تفريغ الجداول المشمولة (بإبطال قيود FK مؤقتاً) ثم إدخال صفوف النسخة بترتيبها
 *    وبالحفاظ على المعرفات — دون migrate:fresh: الاستعادة هدفها المخطط نفسه الذي
 *    وُلدت منه النسخة، وأي انحراف في المخطط (عمود أضيف/حُذف بعد النسخة) يظهر فشلاً
 *    صريحاً في الإدخال بدل امتصاص صامت (fail-closed؛ SCC-ADR-027).
 * 4. مطابقة عدد صفوف كل جدول مع manifest — أي اختلاف فشل صريح.
 */
final class RestoreSccCommand extends Command
{
    protected $signature = 'scc:restore
        {backup : معرف النسخة (اسم مجلد تحت بادئة backups) أو مسار مجلد/manifest كامل}
        {--disk= : قرص التخزين (افتراضي من الإعداد scc.backup.disk)}
        {--path= : بادئة المسار تحت القرص (افتراضي من الإعداد scc.backup.path)}';

    protected $description = 'استعادة نسخة احتياطية SCC بعد التحقق من السلامة وبصمة APP_KEY (فاشل مغلق)';

    public function handle(): int
    {
        $disk = $this->option('disk') ?: (string) config('scc.backup.disk', 'local');
        $root = rtrim((string) ($this->option('path') ?: config('scc.backup.path', 'backups')), '/');
        $store = Storage::disk($disk);

        $dir = $this->resolveBackupDir($store, $root, (string) $this->argument('backup'));

        if ($dir === null) {
            $this->error('Backup directory not found: '.$this->argument('backup'));

            return self::FAILURE;
        }

        // ─── 1) manifest + تحقق سلامة كل ملف قبل أي تعديل على قاعدة البيانات ──
        $manifestRaw = $store->get($dir.'/manifest.json');

        if ($manifestRaw === null) {
            $this->error('manifest.json missing in '.$dir);

            return self::FAILURE;
        }

        /** @var array<string, mixed> $manifest */
        $manifest = json_decode($manifestRaw, true);

        if (! is_array($manifest) || ! isset($manifest['files']) || ! is_array($manifest['files'])) {
            $this->error('Invalid manifest in '.$dir);

            return self::FAILURE;
        }

        /** @var array<string, array{sha256: string, size: int, rows: int}> $files */
        $files = $manifest['files'];
        $corrupted = [];

        foreach ($files as $name => $evidence) {
            $content = $store->get($dir.'/'.$name);

            if ($content === null) {
                $corrupted[] = $name.' (missing)';

                continue;
            }

            if (! hash_equals((string) $evidence['sha256'], hash('sha256', $content))) {
                $corrupted[] = $name.' (checksum mismatch)';
            }
        }

        if ($corrupted !== []) {
            $this->error('Backup integrity check FAILED — nothing was modified:');
            foreach ($corrupted as $item) {
                $this->error('  - '.$item);
            }
            $this->error('Restore aborted. Do not restore from a tampered backup.');

            return self::FAILURE;
        }

        // ─── 2) بصمة APP_KEY — فشل مغلق بلا بديل صامت (SCC-ADR-027) ──────────
        $expectedFingerprint = (string) ($manifest['app_key_fingerprint'] ?? '');
        $currentFingerprint = $this->appKeyFingerprint();

        if ($expectedFingerprint === '' || ! hash_equals($expectedFingerprint, $currentFingerprint)) {
            $this->error('APP_KEY fingerprint mismatch — restore aborted (fail-closed).');
            $this->error('Encrypted columns (license signing keys) decrypt with the ORIGINAL APP_KEY.');
            $this->error('Restore the original APP_KEY value into .env first, then retry. No bypass flag exists by design.');

            return self::FAILURE;
        }

        // ─── 3) تفريغ الجداول المشمولة ثم إدخال صفوف النسخة ────────────────
        // حذف متسق مع FK: على SQLite لا يعمل PRAGMA foreign_keys=OFF داخل معاملة،
        // لذا يُحسب ترتيب حذف طوبولوجي من foreign_key_list (الأبناء قبل الآباء)
        // والإدخال بالعكس (الآباء أولاً). بقية المحركات: FK OFF فعّال داخل المعاملات.
        // migrations يُمسك (حالة المخطط)؛ الجداول العابرة خارج النسخة تفرغ أيضاً
        // حفاظاً على سلامة FK، والإدخال يملأ جداول النسخة حصراً.
        $driver = DB::connection()->getDriverName();
        $purgeTables = [];

        foreach (Schema::getTables() as $schemaTable) {
            $name = (string) $schemaTable['name'];

            if ($name !== 'migrations') {
                $purgeTables[] = $name;
            }
        }

        $deleteOrder = $driver === 'sqlite'
            ? $this->sqliteDeleteOrder($purgeTables)
            : $purgeTables;

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($deleteOrder as $tableName) {
                DB::table($tableName)->delete();
            }

            // الإدخال بالعكس: الآباء قبل الأبناء (مهم على SQLite داخل معاملة)
            foreach (array_reverse($deleteOrder) as $tableName) {
                $file = $tableName.'.jsonl';

                if (! isset($files[$file])) {
                    continue; // جدول في المخطط لا يظهر في النسخة — يفرغ فقط
                }

                $this->insertTable($store, $dir, $tableName, $file);
            }

            // ─── 4) مطابقة الأعداد مع manifest ────────────────────────────
            /** @var array<string, int> $manifestCounts */
            $manifestCounts = $manifest['tables'] ?? [];
            $mismatches = [];

            foreach ($manifestCounts as $table => $expectedRows) {
                $actual = (int) DB::table($table)->count();

                if ($actual !== (int) $expectedRows) {
                    $mismatches[] = sprintf('%s: expected %d, got %d', $table, $expectedRows, $actual);
                }
            }

            if ($mismatches !== []) {
                $this->error('Row-count verification FAILED after insert:');
                foreach ($mismatches as $item) {
                    $this->error('  - '.$item);
                }
                $this->error('Database was restored but does not match the manifest — inspect immediately.');

                return self::FAILURE;
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->info(sprintf(
            'Restore completed from %s (tables: %d, rows: %d) — counts verified against manifest.',
            $dir,
            count($manifestCounts),
            array_sum($manifestCounts),
        ));

        return self::SUCCESS;
    }

    /** إدخال صفوف جدول واحد من ملف النسخة — دفعات 250 صف مع الحفاظ على المعرفات */
    private function insertTable($store, string $dir, string $table, string $file): void
    {
        $content = (string) $store->get($dir.'/'.$file);
        $lines = explode("\n", trim($content));

        if ($lines === ['']) {
            return;
        }

        $rows = [];

        // السطر الأول ترويسة الأعمدة، وكل سطر لاحق صف {"row": {...}}
        foreach (array_slice($lines, 1) as $line) {
            if ($line === '') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (! is_array($decoded) || ! isset($decoded['row']) || ! is_array($decoded['row'])) {
                $this->error("Malformed row in {$file} — restore aborted mid-way.");
                throw new \RuntimeException('Malformed backup row in '.$file);
            }

            $rows[] = $decoded['row'];

            if (count($rows) >= 250) {
                DB::table($table)->insert($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            DB::table($table)->insert($rows);
        }
    }

    /**
     * ترتيب حذف طوبولوجي لـ SQLite من foreign_key_list (الأبناء قبل الآباء) —
     * لأن PRAGMA foreign_keys=OFF no-op داخل معاملة. الدورات (إن وجدت) تُلحق
     * كما هي؛ أي خرق FK حقيقي يفشل بصوت مسموع بدل امتصاص صامت.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function sqliteDeleteOrder(array $tables): array
    {
        $fkParents = [];

        foreach ($tables as $table) {
            $fkParents[$table] = [];

            foreach (DB::select('PRAGMA foreign_key_list("'.$table.'")') as $fk) {
                $parent = (string) $fk->table;

                if ($parent !== $table && in_array($parent, $tables, true)) {
                    $fkParents[$table][] = $parent;
                }
            }
        }

        // عدد الأبناء الباقين لكل جدول (من يشير إليه)
        $remainingChildren = array_fill_keys($tables, 0);

        foreach ($tables as $child) {
            foreach (array_unique($fkParents[$child]) as $parent) {
                $remainingChildren[$parent]++;
            }
        }

        // Kahn: حذف الأطراف أولاً (جداول بلا أبناء) ثم تفكيك الرسم
        $order = [];
        $remaining = $tables;

        while ($remaining !== []) {
            $ready = array_values(array_filter(
                $remaining,
                static fn (string $t): bool => $remainingChildren[$t] === 0,
            ));

            if ($ready === []) {
                // دورة مراجع — تُلحق كما هي: أي خرق FK فعلي يفشل صراحة في الحذف
                $order = array_merge($order, $remaining);
                break;
            }

            foreach ($ready as $table) {
                $order[] = $table;
            }

            $remaining = array_values(array_diff($remaining, $ready));

            foreach ($ready as $table) {
                foreach (array_unique($fkParents[$table]) as $parent) {
                    $remainingChildren[$parent]--;
                }
            }
        }

        return $order;
    }

    /** قبول: اسم مجلد تحت البادئة الافتراضية، أو مسار كامل، أو مسار manifest */
    private function resolveBackupDir($store, string $root, string $input): ?string
    {
        $candidates = [$input, $root.'/'.$input, $root.'/'.$input.'/manifest.json'];

        foreach ($candidates as $candidate) {
            if (str_ends_with($candidate, 'manifest.json')) {
                $dir = mb_substr($candidate, 0, -mb_strlen('/manifest.json'));

                if ($store->exists($dir.'/manifest.json')) {
                    return $dir;
                }

                continue;
            }

            if ($store->exists($candidate.'/manifest.json')) {
                return $candidate;
            }
        }

        return null;
    }

    private function appKeyFingerprint(): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            return 'empty';
        }

        $raw = str_starts_with($key, 'base64:') ? base64_decode(mb_substr($key, 7), true) : $key;

        return hash('sha256', (string) $raw);
    }
}
