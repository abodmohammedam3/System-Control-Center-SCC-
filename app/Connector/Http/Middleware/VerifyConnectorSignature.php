<?php

namespace App\Connector\Http\Middleware;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Connector\Support\Envelope;
use App\Connector\Support\NonceStore;
use App\Connector\Support\Signature;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Settings\Services\SettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * وسيط مصادقة قناة Connector (خطة التنفيذ §4.8، مواصفات البناء §7.2) — الترتيب مقصود:
 * 1. اكتمال الترويسات وشكلها.
 * 2. حل الاعتماد من X-SCC-Key-Id وحده — الربط بالتثبيت من المفتاح المصادق عليه،
 *    ولا يُقبل installation_id من جسم الطلب أبداً (§4.8).
 * 3. حد المعدل لكل key_id قبل فحص التوقيع (يمنع تخمين HMAC بالجرف).
 * 4. انحراف الساعة ±clock_skew_sec (افتراضي 300).
 * 5. إدعاء الـ nonce ذرياً قبل فحص التوقيع — إعادة الإرسال تُلتقط حتى لو كان توقيعها صحيحاً.
 * 6. فحص التوقيع بـ hash_equals.
 * 7. بعد نجاح المصادقة فقط: فرض حالة التثبيت (suspended/expired/archived مرفوضة)،
 *    وتحديث last_used_at، ومسح عداد المعدل.
 */
final class VerifyConnectorSignature
{
    /** الأنواع المسموح إرسالها من تثبيت غير نشط بعد المصادقة. */
    private const ALLOWED_INSTALLATION_STATUSES = ['pending_activation', 'active', 'maintenance'];

    public function handle(Request $request, Closure $next)
    {
        $keyId = (string) $request->header('X-SCC-Key-Id', '');
        $timestamp = (string) $request->header('X-SCC-Timestamp', '');
        $nonce = (string) $request->header('X-SCC-Nonce', '');
        $signature = (string) $request->header('X-SCC-Signature', '');

        if ($keyId === '' || $timestamp === '' || $nonce === '' || $signature === '') {
            throw new ConnectorException(ConnectorError::MissingHeaders, 'ترويسات المصادقة SCC غير مكتملة.');
        }

        if (mb_strlen($keyId) > 64 || mb_strlen($nonce) > 128 || mb_strlen($nonce) < 8
            || ! ctype_digit($timestamp) || mb_strlen($signature) !== 64 || ! ctype_xdigit($signature)) {
            throw new ConnectorException(ConnectorError::InvalidSignature, 'شكل ترويسات المصادقة SCC غير صالح.');
        }

        /** @var InstallationCredential|null $credential */
        $credential = InstallationCredential::query()
            ->where('key_id', $keyId)
            ->with('installation')
            ->first();

        if ($credential === null) {
            // لا كشف عن وجود المفتاح من عدمه — نفس كود التوقيع الخاطئ
            throw new ConnectorException(ConnectorError::InvalidSignature, 'مصادقة Connector فشلت.');
        }

        // اعتماد ملغى أو منتهي يُرفض فوراً قبل أي عمل آخر (بند اختبارات M6: Key ملغى)
        if (! $credential->isUsable()) {
            throw new ConnectorException(ConnectorError::CredentialUnusable, 'اعتماد Connector غير قابل للاستخدام.');
        }

        $limiterKey = 'connector:'.$keyId;
        $maxAttempts = max(1, (int) SettingsRepository::get('api_rate_limit_per_min', 60));

        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            return Envelope::fail(ConnectorError::RateLimited, 'تجاوزت معدل الطلبات المسموح. أعد المحاولة لاحقاً.')
                ->withHeaders(['Retry-After' => (string) max(1, RateLimiter::availableIn($limiterKey))]);
        }

        RateLimiter::hit($limiterKey, 60);

        // انحراف الساعة — قبل الإدعاء الذري للـ nonce حتى لا تُستهلك nonces بأزمنة مكررة قديمة
        $skew = max(30, (int) SettingsRepository::get('clock_skew_sec', 300));
        $now = now()->getTimestamp();

        if (abs($now - (int) $timestamp) > $skew) {
            throw new ConnectorException(ConnectorError::ClockSkew, 'فرق وقت الطلب عن الخادم يتجاوز المسموح.');
        }

        if (! NonceStore::claim($keyId, $nonce)) {
            throw new ConnectorException(ConnectorError::ReplayDetected, 'الطلب مكرر (Nonce مستخدم سابقاً).');
        }

        $expected = Signature::compute(
            Signature::message($request->getMethod(), $request->getPathInfo(), $timestamp, $nonce, (string) $request->getContent()),
            (string) $credential->secret_encrypted,
        );

        if (! Signature::matches($expected, $signature)) {
            throw new ConnectorException(ConnectorError::InvalidSignature, 'مصادقة Connector فشلت.');
        }

        $installation = $credential->installation;

        if ($installation === null || $installation->trashed()) {
            throw new ConnectorException(ConnectorError::CredentialUnusable, 'اعتماد Connector غير قابل للاستخدام.');
        }

        if (! in_array($installation->status, self::ALLOWED_INSTALLATION_STATUSES, true)) {
            throw new ConnectorException(
                ConnectorError::InstallationSuspended,
                'التثبيت غير نشط — الحالة الحالية تمنع الاتصال.',
                ['status' => $installation->status],
            );
        }

        // حد المعدل API يتراكم عبر النافذة المتدحرجة (60 ثانية) — النجاح لا يصفّره
        // (الفرق عن نمط تسجيل الدخول: هنا قناة قياس معدل لا حماية جرف).
        if ($credential->last_used_at === null || $credential->last_used_at->lt(now()->subMinute())) {
            $credential->forceFill(['last_used_at' => now()])->save();
        }

        $request->attributes->set('connector.credential', $credential);
        $request->attributes->set('connector.installation', $installation);
        $request->attributes->set('connector.key_id', $keyId);

        return $next($request);
    }
}
