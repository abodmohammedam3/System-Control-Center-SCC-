<?php

namespace App\Connector\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * الغلاف الموحد لاستجابات Connector API (خطة التنفيذ §4.9):
 * { "ok": bool, "data": {}, "error": {"code","message"}|null, "server_time": "ISO-8601 UTC" }.
 * كل استجابات القناة تمر من هنا حصرياً حتى لا يتجاوز الشكل أبداً.
 */
final class Envelope
{
    /** @param  array<string, mixed>  $data */
    public static function ok(array $data = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'data' => $data,
            'error' => null,
            'server_time' => Carbon::now()->utc()->toIso8601String(),
        ], $status);
    }

    /** @param  array<string, mixed>  $details بيانات اختيارية مقتصرة داخل error (مثل حقول التحقق). */
    public static function fail(ConnectorError $code, string $message, array $details = []): JsonResponse
    {
        $error = [
            'code' => $code->value,
            'message' => $message,
        ];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return response()->json([
            'ok' => false,
            'data' => null,
            'error' => $error,
            'server_time' => Carbon::now()->utc()->toIso8601String(),
        ], $code->status());
    }
}
