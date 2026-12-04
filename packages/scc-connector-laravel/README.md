# scc/scc-connector-laravel

حزمة Laravel تربط نظام عميل بمركز **System Control Center (SCC)** عبر قناة موقّعة `/api/connector/v1`.

## التثبيت

```bash
composer require scc/scc-connector-laravel
php artisan vendor:publish --tag=scc-connector-config
```

## الإعداد

في `.env` لنظام العميل:

```env
SCC_BASE_URL=https://scc.example.com
SCC_KEY_ID=scc_xxxxxxxx          # من صفحة التثبيت في SCC
SCC_SECRET=xxxxxxxx              # يُعرض مرة واحدة عند الإنشاء/التدوير — لا يُسجل
```

## الاستخدام

```php
use Scc\Connector\Client\SccConnectorClient;

$scc = app(SccConnectorClient::class);

$scc->handshake([['name' => 'Core API', 'type' => 'backend_api', 'version' => '1.0.0']]);

$license = $scc->fetchLicense();   // رمز موقّع EdDSA — تحقق محلي دون شبكة:
$decision = \Scc\Connector\License\LicenseVerifier::verify(
    $license['data']['license']['token'],
    hex2bin($license['data']['public_key']),
);

$scc->heartbeat(['health' => 'ok', 'connector_version' => '1.0.0']);
$commands = $scc->pollCommands();
foreach ($commands['data']['commands'] as $command) {
    $scc->reportCommandResult($command['id'], 'succeeded', ['handled' => true]);
}
```

## الأمان

- كل طلب موقّع HMAC-SHA256 بترويسات `X-SCC-*` وnonce فريد — الصيغة في `docs/CONNECTOR_PROTOCOL.md` داخل SCC.
- السر لا يُسجل ولا يُعرض؛ الإرسال HTTPS/TLS فقط في الإنتاج.
- إعادة المحاولة على فشل الشبكة آمنة عبر `X-SCC-Idempotency-Key` (تضبطه الحزمة تلقائياً على تقرير النتائج).

## التحقق المحلي من الترخيص

`LicenseVerifier` + `Ed25519` مكوّنان نقيان (بلا شبكة ولا قاعدة بيانات ولا Carbon) —
القرار الزمني: active → grace (تحذير) → expired، وrevoked/suspended إداري —
مطابق لمنطق SCC حرفياً (SCC-ADR-019/021).
