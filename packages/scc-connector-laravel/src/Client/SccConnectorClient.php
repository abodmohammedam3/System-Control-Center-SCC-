<?php

namespace Scc\Connector\Client;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Scc\Connector\Config\SccConnectorConfig;
use Scc\Connector\Support\RequestSigner;

/**
 * عميل قناة SCC Connector — حزمة Laravel تُثبَّت في نظام العميل
 * (خطة التنفيذ §4.7: Handshake، Heartbeat، جلب الترخيص الموقّع، Polling للأوامر).
 *
 * مبادئ البروتوكول:
 * - كل الاتصالات Outbound HTTPS من العميل إلى SCC — لا Webhook وارد.
 * - كل طلب موقّع HMAC-SHA256 بترويسات X-SCC-* مع nonce فريد لكل طلب.
 * - X-SCC-Idempotency-Key على العمليات المغيرة للحالة (إعادة المحاولة الآمنة).
 * - إعادة المحاولة على فشل الشبكة مسؤولية المستدعي أو sendOnce/retry wrapper —
 *   v1 يعيد الاستجابة الخام ويرمي استثناء للفشل القاسي.
 */
class SccConnectorClient
{
    /** @var callable|null بديل النقل للتكامل داخل العمليات (اختبارات E2E). */
    protected $transport = null;

    public function __construct(protected readonly SccConnectorConfig $config) {}

    /** استبدال طبقة النقل — يُستخدم في اختبارات التكامل داخل عملية SCC نفسها. */
    public function withTransport(?callable $transport): static
    {
        $this->transport = $transport;

        return $this;
    }

    /** أول ربط — تعريف Connector ومكوناته، واستقبال الإعدادات والمفتاح العام. */
    public function handshake(array $components, array $environment = [], array $options = []): array
    {
        $payload = array_filter([
            'connector_version' => $options['connector_version'] ?? '1.0.0',
            'components' => $components,
            'environment' => $environment ?: null,
        ], fn ($value) => $value !== null);

        return $this->send('POST', '/handshake', $payload, idempotencyKey: $options['idempotency_key'] ?? null);
    }

    /** نبضة دورية انتهازية — تُستدعى عند طلبات التطبيق أو من مجدول اختياري. */
    public function heartbeat(array $payload = []): array
    {
        return $this->send('POST', '/heartbeat', $payload, idempotencyKey: null);
    }

    /** جلب أحدث ترخيص موقّع — يُخزن محلياً ويُتحقق منه دون شبكة (LicenseVerifier). */
    public function fetchLicense(): array
    {
        return $this->send('GET', '/license');
    }

    /** سحب الأوامر المعلقة (Polling) — لا أمر وارد إلى العميل. */
    public function pollCommands(): array
    {
        return $this->send('GET', '/commands');
    }

    /** تقرير نتيجة أمر — Idempotent على مستوى SCC (الأمر النهائي يعيد حالته). */
    public function reportCommandResult(string $commandId, string $status, ?array $result = null): array
    {
        return $this->send(
            'POST',
            "/commands/{$commandId}/result",
            array_filter([
                'status' => $status,
                'result' => $result,
            ], fn ($value) => $value !== null),
            idempotencyKey: 'cmd-result-'.$commandId,
        );
    }

    /** حالة جلسة الدعم وصلاحياتها المتبقية وهوية الموظف — M8 (مواصفات البناء §7.3/§7.6). */
    public function supportSession(string $sessionId): array
    {
        return $this->send('GET', '/support/session/'.$sessionId);
    }

    /** تسجيل حدث منفذ أثناء جلسة الدعم — الفحص النهائي للـ Scopes خادمي في SCC. */
    public function reportSupportEvent(string $sessionId, string $type, ?array $detail = null, ?string $idempotencyKey = null): array
    {
        return $this->send(
            'POST',
            "/support/session/{$sessionId}/events",
            array_filter([
                'type' => $type,
                'detail' => $detail,
            ], fn ($value) => $value !== null),
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * تقرير تحديث — M9 (خطة التنفيذ §4.9: POST /updates/report؛ §8-M9:
     * تسجيل بدء ونتيجة التحديث). SCC يفرض خادمياً أن أي بدء/نجاح يتطلب موافقة
     * عميل معتمدة وغير مستهلكة — UPDATE_NOT_APPROVED وإلا. الإصدار المعرف
     * يأتي من available_updates في النبضة؛ مفتاح Idempotency إلزامي عملياً
     * لإعادة المحاولة الآمنة على فشل الشبكة (§4.8).
     *
     * @param  'started'|'succeeded'|'failed'  $status
     */
    public function reportUpdate(string $releaseId, string $componentId, string $status, ?string $errorSummary = null, ?string $idempotencyKey = null): array
    {
        return $this->send(
            'POST',
            '/updates/report',
            array_filter([
                'release_id' => $releaseId,
                'component_id' => $componentId,
                'status' => $status,
                'error_summary' => $errorSummary,
            ], fn ($value) => $value !== null),
            idempotencyKey: $idempotencyKey ?? 'update-'.$releaseId.'-'.$status,
        );
    }

    /**
     * إرسال موقّع واحد — يستخدم طبقة النقل المعرفة أو Laravel HTTP client.
     *
     * @return array{ok: bool, data: array|null, error: array|null, server_time: string}
     */
    public function send(string $method, string $path, ?array $payload = null, ?string $idempotencyKey = null): array
    {
        $body = $payload === null || $payload === []
            ? ''
            : (string) json_encode($payload, JSON_UNESCAPED_SLASHES);

        if ($body === '' && $payload !== null) {
            $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
        }

        $headers = $this->signedHeaders(strtoupper($method), '/api/connector/v1'.$path, $body);

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['X-SCC-Idempotency-Key'] = $idempotencyKey;
        }

        if ($this->transport !== null) {
            return ($this->transport)($method, '/api/connector/v1'.$path, $headers, $body);
        }

        $request = Http::baseUrl($this->config->baseUrl)
            ->timeout($this->config->timeoutSeconds)
            ->when(! $this->config->verifyTls, fn ($client) => $client->withoutVerifying())
            ->withHeaders($headers);

        try {
            $response = match (strtoupper($method)) {
                'GET' => $request->get('/api/connector/v1'.$path),
                // الجسم المرسل يجب أن يطابق الجسم الموقّع حرفياً — حتى الفراغ
                'POST' => $request->withBody($body, 'application/json')->post('/api/connector/v1'.$path),
                default => throw new \InvalidArgumentException("Unsupported method [{$method}]."),
            };
        } catch (ConnectionException $exception) {
            // §4.7: فشل الشبكة لا ينهار النظام المحلي — استثناء واضح يعاد المحاولة به
            throw new SccConnectionException('SCC connection failed: '.$exception->getMessage(), 0, $exception);
        }

        $decoded = $response->json();

        if (! is_array($decoded) || ! array_key_exists('ok', $decoded)) {
            throw new SccProtocolException("SCC responded with a malformed envelope [{$response->status()}].", $response->status());
        }

        return $decoded;
    }

    /** ترويسات الطلب الموقّع — nonce فريد 32 hex لكل طلب. */
    protected function signedHeaders(string $method, string $path, string $body): array
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));

        $message = RequestSigner::message($method, $path, $timestamp, $nonce, $body);

        return [
            'X-SCC-Key-Id' => $this->config->keyId,
            'X-SCC-Timestamp' => $timestamp,
            'X-SCC-Nonce' => $nonce,
            'X-SCC-Signature' => RequestSigner::sign($message, $this->config->secret),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }
}
