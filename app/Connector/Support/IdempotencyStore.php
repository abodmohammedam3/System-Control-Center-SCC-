<?php

namespace App\Connector\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * مخزن Idempotency لطلبات Connector المغيرة للحالة (X-SCC-Idempotency-Key — §4.8):
 * - نفس (key_id, idempotency_key) مع نفس بصمة الجسم يعيد الاستجابة المخزنة حرفياً.
 * - نفس المفتاح مع بصمة مختلفة يرفض IDEMPOTENCY_CONFLICT — لا خلط نتائج عمليتين مختلفتين.
 * - تُخزَّن الاستجابات 2xx فقط؛ حياة السجل 24 ساعة مع تنظيف مجدول (§11).
 */
final class IdempotencyStore
{
    public const TTL_HOURS = 24;

    /**
     * جلب السجل الموجود لمفتاح معطى.
     *
     * @return object{response_status: int, response_body: string, request_hash: string}|null
     */
    public static function find(string $keyId, string $idempotencyKey): ?object
    {
        $row = DB::table('idempotency_records')
            ->where('key_id', $keyId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        return $row === null ? null : $row;
    }

    /** تخزين استجابة ناجحة — تجاهل صامت عند سباق طلبين متطابقين. */
    public static function store(string $keyId, string $idempotencyKey, string $endpoint, string $requestHash, int $status, string $body): void
    {
        try {
            DB::table('idempotency_records')->insert([
                'id' => (string) Str::ulid(),
                'key_id' => $keyId,
                'idempotency_key' => $idempotencyKey,
                'endpoint' => $endpoint,
                'request_hash' => $requestHash,
                'response_status' => $status,
                'response_body' => $body,
                'expires_at' => now()->addHours(self::TTL_HOURS),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // طلبان متطابقان وصلان معاً — الأول خزّن الاستجابة نفسها؛ لا شيء يُفعل
        }
    }
}
