<?php

namespace App\Connector\Http\Middleware;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Connector\Support\IdempotencyStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط Idempotency لطلبات Connector المغيرة للحالة (خطة التنفيذ §4.8):
 * X-SCC-Idempotency-Key اختياري — عند تمريره:
 * - أول طلب: تُنفذ العملية وتُخزَّن استجابة 2xx مع بصمة الجسم.
 * - إعادة نفس الطلب (نفس المفتاح ونفس الجسم): تعاد الاستجابة المخزنة حرفياً دون إعادة تنفيذ.
 * - نفس المفتاح بجسم مختلف: IDEMPOTENCY_CONFLICT — لا خلط نتائج عمليتين.
 * يعمل بعد وسيط التوقيع (يستخدم key_id من سمات الطلب).
 */
final class ConnectorIdempotency
{
    public function handle(Request $request, Closure $next)
    {
        $idempotencyKey = trim((string) $request->header('X-SCC-Idempotency-Key', ''));

        if ($idempotencyKey === '') {
            return $next($request);
        }

        if (mb_strlen($idempotencyKey) > 128) {
            throw new ConnectorException(ConnectorError::ValidationError, 'مفتاح Idempotency يتجاوز 128 حرفاً.');
        }

        $keyId = (string) $request->attributes->get('connector.key_id');
        $requestHash = hash('sha256', (string) $request->getContent());
        $endpoint = $request->getPathInfo();

        $existing = IdempotencyStore::find($keyId, $idempotencyKey);

        if ($existing !== null) {
            if (! hash_equals($existing->request_hash, $requestHash)) {
                throw new ConnectorException(
                    ConnectorError::IdempotencyConflict,
                    'المفتاح Idempotency مستخدم لطلب مختلف سابقاً.',
                );
            }

            return response($existing->response_body, $existing->response_status)
                ->header('Content-Type', 'application/json')
                ->header('X-SCC-Idempotent-Replay', 'true');
        }

        $response = $next($request);

        if ($response instanceof Response && $response->isSuccessful()) {
            IdempotencyStore::store(
                $keyId,
                $idempotencyKey,
                $endpoint,
                $requestHash,
                $response->getStatusCode(),
                $response->getContent(),
            );
        }

        return $response;
    }
}
