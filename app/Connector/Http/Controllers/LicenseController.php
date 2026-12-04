<?php

namespace App\Connector\Http\Controllers;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Connector\Support\Envelope;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Services\SigningKeyService;
use Illuminate\Http\Request;

/**
 * GET /license — جلب أحدث ترخيص موقّع (مواصفات البناء §7.5):
 * يعيد أحدث رمز موقّع للتثبيت بأي حالة غير مسودة (المتحقق المحلي لدى Connector
 * يفصل القرار زمنياً وإدارياً — suspended/منتهٍ يصلان للـ Connector ليعرض التحذير).
 * المفتاح العام المعاد يطابق kid الرمز نفسه (دعم التدوير). لا رمز إطلاقاً →
 * LICENSE_EXPIRED (لا إذن بلا ترخيص).
 */
final class LicenseController
{
    public function __invoke(Request $request)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');

        /** @var License|null $license */
        $license = License::query()
            ->where('installation_id', (string) $installation->getKey())
            ->whereNotNull('signed_token')
            ->orderByDesc('version')
            ->first();

        if ($license === null) {
            throw new ConnectorException(ConnectorError::LicenseExpired, 'لا يوجد ترخيص موقّع لهذا التثبيت.');
        }

        $signingKey = SigningKeyService::byKid((string) $license->last_issued_token_kid);

        return Envelope::ok([
            'license' => [
                'kid' => $license->last_issued_token_kid,
                'token' => $license->signed_token,
                'status' => $license->status,
                'starts_at' => $license->starts_at->clone()->utc()->toIso8601String(),
                'ends_at' => $license->ends_at->clone()->utc()->toIso8601String(),
                'grace_period_days' => $license->grace_period_days,
                'license_version' => $license->version,
            ],
            'public_key' => $signingKey?->public_key_hex,
        ]);
    }
}
