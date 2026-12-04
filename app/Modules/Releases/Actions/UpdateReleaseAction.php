<?php

namespace App\Modules\Releases\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Releases\Models\Release;
use App\Modules\Releases\Services\Semver;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تعديل إصدار — M9 (خطة التنفيذ §4.13: «تحديد الإلزامي مع موعد نهائي»).
 * ضوابط التعديل الخادمية (ADR-024):
 * - draft: كل الحقول القابلة للتعديل (version/channel/notes/إلزامية/رابط+checksum).
 * - released: الإلزامية ومواعيدها والملاحظات فقط — الإصدار المنشور ثابت هويته؛
 *   أي تغيير في الإصدار نفسه يتطلب إصداراً جديداً (سجل التوزيع يعتمد عليه).
 * - withdrawn نهائية — لا تعديل.
 * - checksum إلزامي مع download_url وبصيغة 64 hex في كل مسار.
 */
final class UpdateReleaseAction
{
    public function __invoke(
        User $actor,
        Release $release,
        array $data,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Release {
        if ($release->status === Release::STATUS_WITHDRAWN) {
            throw ValidationException::withMessages([
                'status' => __('releases.withdrawn_immutable'),
            ]);
        }

        $isDraft = $release->status === Release::STATUS_DRAFT;

        $old = $release->only(['version', 'channel', 'notes', 'is_mandatory', 'mandatory_after', 'download_url', 'checksum_sha256']);

        $updates = [];

        if ($isDraft) {
            if (array_key_exists('version', $data)) {
                $version = trim((string) $data['version']);

                if (Semver::parse($version) === null) {
                    throw ValidationException::withMessages([
                        'version' => __('releases.invalid_version'),
                    ]);
                }

                if ($version !== $release->version) {
                    $duplicate = Release::query()
                        ->where('product_id', $release->product_id)
                        ->where('component_id', $release->component_id)
                        ->where('version', $version)
                        ->whereKeyNot($release->getKey())
                        ->exists();

                    if ($duplicate) {
                        throw ValidationException::withMessages([
                            'version' => __('releases.version_exists'),
                        ]);
                    }
                }

                $updates['version'] = $version;
            }

            if (array_key_exists('channel', $data)) {
                $channel = (string) $data['channel'];

                if (! in_array($channel, Release::CHANNELS, true)) {
                    throw ValidationException::withMessages([
                        'channel' => __('releases.invalid_channel'),
                    ]);
                }

                $updates['channel'] = $channel;
            }
        }

        if (array_key_exists('notes', $data)) {
            $updates['notes'] = $data['notes'] !== null && $data['notes'] !== '' ? (string) $data['notes'] : null;
        }

        if (array_key_exists('is_mandatory', $data)) {
            $updates['is_mandatory'] = (bool) $data['is_mandatory'];
        }

        if (array_key_exists('mandatory_after', $data)) {
            $updates['mandatory_after'] = $data['mandatory_after'] !== null && $data['mandatory_after'] !== ''
                ? $data['mandatory_after']
                : null;
        }

        $isMandatory = $updates['is_mandatory'] ?? $release->is_mandatory;
        $mandatoryAfter = array_key_exists('mandatory_after', $updates)
            ? $updates['mandatory_after']
            : $release->mandatory_after;

        if ($mandatoryAfter !== null && ! $isMandatory) {
            throw ValidationException::withMessages([
                'mandatory_after' => __('releases.mandatory_after_requires_mandatory'),
            ]);
        }

        // الرابط والـ checksum للـ draft فقط — الإصدار المنشور ثابت مصدره (ADR-024)
        if ($isDraft && (array_key_exists('download_url', $data) || array_key_exists('checksum_sha256', $data))) {
            $downloadUrl = array_key_exists('download_url', $data)
                ? ($data['download_url'] !== null && $data['download_url'] !== '' ? (string) $data['download_url'] : null)
                : $release->download_url;

            $checksum = array_key_exists('checksum_sha256', $data)
                ? ($data['checksum_sha256'] !== null && strtolower(trim((string) $data['checksum_sha256'])) !== ''
                    ? strtolower(trim((string) $data['checksum_sha256']))
                    : null)
                : $release->checksum_sha256;

            if ($downloadUrl !== null && $checksum === null) {
                throw ValidationException::withMessages([
                    'checksum_sha256' => __('releases.checksum_required_with_download'),
                ]);
            }

            if ($checksum !== null && preg_match('/^[0-9a-f]{64}$/', $checksum) !== 1) {
                throw ValidationException::withMessages([
                    'checksum_sha256' => __('releases.invalid_checksum'),
                ]);
            }

            $updates['download_url'] = $downloadUrl;
            $updates['checksum_sha256'] = $checksum;
        }

        if ($updates === []) {
            return $release;
        }

        return DB::transaction(function () use ($release, $updates, $old, $actor, $ip, $userAgent): Release {
            $release->fill($updates)->save();

            $new = $release->only(array_keys($updates));

            AuditLogger::log('releases.updated', Release::class, (string) $release->getKey(), $old, $new, [
                'version' => $release->version,
            ], $ip, $userAgent, null, $actor);

            return $release->refresh();
        });
    }
}
