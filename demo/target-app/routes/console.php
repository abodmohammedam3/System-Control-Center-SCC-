<?php

use Illuminate\Support\Facades\Schedule;
use Scc\Connector\Client\SccConnectorClient;
use Scc\Connector\License\LicenseVerifier;

/**
 * Demo Target App — أوامر إثبات قناة SCC Connector (خطة التنفيذ §8-M6:
 * «Demo App يتصل فعلياً ويظهر Online/Offline»).
 *
 * الإعداد: انسخ .env.example إلى .env ثم اضبط SCC_BASE_URL وSCC_KEY_ID وSCC_SECRET
 * من صفحة التثبيت في SCC (السر يُعرض مرة واحدة).
 */
if (! class_exists(SccConnectorClient::class)) {
    return; // الحزمة غير مثبتة بعد — composer install
}

$scc = fn (): SccConnectorClient => app(SccConnectorClient::class);

Artisan::command('scc:handshake', function () use ($scc): void {
    $response = $scc()->handshake([
        ['name' => 'Demo Core API', 'type' => 'backend_api', 'version' => '1.0.0'],
        ['name' => 'Demo Web', 'type' => 'web'],
    ], [
        'php_version' => PHP_VERSION,
        'os' => PHP_OS_FAMILY,
    ]);

    $this->table(['field', 'value'], [
        ['ok', var_export($response['ok'], true)],
        ['installation_status', $response['data']['installation']['status'] ?? '-'],
        ['activated', var_export($response['data']['installation']['activated'] ?? false, true)],
        ['heartbeat_interval_sec', $response['data']['settings']['heartbeat_interval_sec'] ?? '-'],
        ['license_kid', $response['data']['license']['kid'] ?? '-'],
    ]);
})->purpose('أول ربط مع SCC — Handshake');

Artisan::command('scc:heartbeat {--health=ok}', function (string $health) use ($scc): void {
    // نبضة انتهازية تحمل آخر kid معروف محلياً إن وُجد (يقلل العرض)
    $knownKid = null;

    if (is_file(storage_path('app/scc-license.json'))) {
        $knownKid = json_decode((string) file_get_contents(storage_path('app/scc-license.json')), true)['kid'] ?? null;
    }

    $response = $scc()->heartbeat([
        'health' => in_array($health, ['ok', 'degraded'], true) ? $health : 'ok',
        'connector_version' => '1.0.0',
        'app_version' => '1.0.0',
        'license_kid' => $knownKid,
    ]);

    $this->info($response['ok']
        ? 'Heartbeat sent — installation: '.($response['data']['installation']['status'] ?? '?')
            .', connection: '.($response['data']['installation']['connection_status'] ?? '?')
        : 'Heartbeat rejected: '.($response['error']['code'] ?? '?'));
})->purpose('إرسال نبضة واحدة');

Artisan::command('scc:license', function () use ($scc): void {
    $response = $scc()->fetchLicense();

    if (! $response['ok']) {
        $this->error('License fetch failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $publicKey = hex2bin((string) $response['data']['public_key']);
    $decision = LicenseVerifier::verify(
        (string) $response['data']['license']['token'],
        (string) $publicKey,
        null,
        null, // الربط اختياري هنا — يمكن ضبط uid المحلي للتحقق الصارم
    );

    file_put_contents(storage_path('app/scc-license.json'), json_encode([
        'kid' => $response['data']['license']['kid'],
        'token' => $response['data']['license']['token'],
        'public_key' => $response['data']['public_key'],
    ]));

    $this->table(['field', 'value'], [
        ['kid', $response['data']['license']['kid']],
        ['status (SCC)', $response['data']['license']['status']],
        ['local decision', $decision->decision],
        ['operational', var_export($decision->isOperational(), true)],
        ['stored locally', storage_path('app/scc-license.json')],
    ]);
})->purpose('جلب أحدث ترخيص موقّع والتحقق المحلي منه');

Artisan::command('scc:poll', function () use ($scc): void {
    $response = $scc()->pollCommands();

    if (! $response['ok']) {
        $this->error('Poll failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $commands = $response['data']['commands'] ?? [];

    if ($commands === []) {
        $this->info('No pending commands.');

        return;
    }

    foreach ($commands as $command) {
        // محاكاة تنفيذ الأمر — القائمة البيضاء المغلقة فقط، بلا أي تنفيذ نصي
        $result = ['handled' => true, 'type' => $command['type']];

        $report = $scc()->reportCommandResult($command['id'], 'succeeded', $result);

        $this->info($command['id'].' ['.$command['type'].'] → '.($report['ok'] ? $report['data']['command']['status'] : 'report_failed'));
    }
})->purpose('سحب الأوامر المعلقة وتقرير نتائجها');

Artisan::command('scc:loop {--times=3} {--sleep=30}', function (int $times, int $sleep): void {
    // حلقة مراقبة قصيرة تثبت Online ثم توقف للسماح بـ Offline عند التوقف
    $this->info('Running '.$times.' heartbeats with '.$sleep.'s sleep — Ctrl+C للتوقف وترك التثبيت ينقطع.');

    for ($i = 0; $i < $times; $i++) {
        $this->call('scc:heartbeat');
        $this->call('scc:poll');

        if ($i < $times - 1) {
            sleep(max(2, $sleep));
        }
    }
})->purpose('حلقة نبضات متكررة لإثبات Online ثم توقف لإثبات Offline');

// جلسات الدعم — M8 (مواصفات البناء §7.6): جلب حالة الجلسة وعرض Scopes المسموحة
// وهوية الموظف داخل النظام، ثم تقرير أحداث ضمن Scopes الجلسة حصراً — أي حدث
// خارج Scopes يرفضه SCC خادمياً (SUPPORT_SCOPE_NOT_ALLOWED).
Artisan::command('scc:support {session_id}', function (string $session_id) use ($scc): void {
    $response = $scc()->supportSession($session_id);

    if (! $response['ok']) {
        $this->error('Support session fetch failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $session = $response['data']['session'];

    $this->table(['field', 'value'], [
        ['id', $session['id']],
        ['status', $session['status']],
        ['agent (FR-SUP-008)', $session['agent']['name'] ?? '-'],
        ['scopes', implode(', ', $session['scopes'] ?: ['-'])],
        ['expires_at', $session['expires_at'] ?? '-'],
        ['remaining_seconds', $session['remaining_seconds'] ?? '-'],
        ['session_token', ! empty($session['session_token']) ? 'present (short-lived)' : '-'],
    ]);
})->purpose('جلب حالة جلسة الدعم وعرض صلاحياتها وهوية الموظف');

Artisan::command('scc:support-event {session_id} {type}', function (string $session_id, string $type) use ($scc): void {
    $response = $scc()->reportSupportEvent($session_id, $type, ['by' => 'demo'], 'demo-'.uniqid());

    if (! $response['ok']) {
        $this->error('Event rejected: '.($response['error']['code'] ?? '?').' — '.($response['error']['message'] ?? ''));

        return;
    }

    $this->info($response['data']['event']['type'].' ['.$response['data']['event']['scope'].'] recorded at '.$response['data']['event']['occurred_at']);
})->purpose('تسجيل حدث دعم ضمن Scopes الجلسة — الأنواع الخارجية ترفض خادمياً');

// التحديثات — M9 (خطة التنفيذ §8-M9؛ مسار E2E-E): عرض التحديثات المتاحة من
// النبضة مع حالة الموافقة والإلزامية، وتقرير بدء/نجاح/فشل التحديث — SCC يرفض
// خادمياً أي بدء دون موافقة عميل معتمدة (UPDATE_NOT_APPROVED — لا تثبيت صامت).
Artisan::command('scc:updates', function () use ($scc): void {
    $response = $scc()->heartbeat(['health' => 'ok']);

    if (! $response['ok']) {
        $this->error('Heartbeat failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $updates = $response['data']['available_updates'] ?? [];

    if ($updates === []) {
        $this->info('No available updates.');

        return;
    }

    $rows = array_map(fn (array $update): array => [
        $update['release_id'],
        $update['component_name'] ?? '-',
        ($update['current_version'] ?? '-').' → '.$update['target_version'],
        $update['channel'],
        ! empty($update['is_mandatory']) ? 'mandatory' : 'optional',
        $update['approval_status'],
    ], $updates);

    $this->table(['release_id', 'component', 'version', 'channel', 'mandatory', 'approval'], $rows);
})->purpose('عرض التحديثات المتاحة لحالة التثبيت من النبضة الأخيرة');

Artisan::command('scc:report-update {release_id} {component_id} {status} {--error=}', function (string $release_id, string $component_id, string $status, ?string $error) use ($scc): void {
    if (! in_array($status, ['started', 'succeeded', 'failed'], true)) {
        $this->error('status must be started | succeeded | failed');

        return;
    }

    $response = $scc()->reportUpdate($release_id, $component_id, $status, $error);

    if (! $response['ok']) {
        $this->error('Report rejected: '.($response['error']['code'] ?? '?').' — '.($response['error']['message'] ?? ''));

        return;
    }

    $this->info('Update report ['.$response['data']['report']['status'].'] recorded — '
        .$response['data']['previous_version'].' → '.$response['data']['target_version']
        .' at '.$response['data']['reported_at']);
})->purpose('تقرير بدء/نجاح/فشل تحديث — البدء بدون موافقة معتمدة يرفض خادمياً');

// مجدول اختياري — إن دعمت الاستضافة Cron/Queue (خطة التنفيذ §4.7: Heartbeat انتهازياً
// عند طلبات التطبيق، والجدولة اختيارية إن دعمت البيئة).
Schedule::command('scc:heartbeat')->everyFiveMinutes();
Schedule::command('scc:poll')->everyFiveMinutes();
