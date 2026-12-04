<?php

namespace App\Modules\Releases\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use App\Modules\Releases\Services\Semver;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تسجيل إصدار جديد لمكون منتج — M9 (خطة التنفيذ §4.13/§8-M9: «إنشاء الإصدارات
 * وربطها بالمكونات»). الفحوص الخادمية:
 * - المنتج نشط (الإصدارات للمنتجات النشطة — retired/draft ترفض) والمكون ابن نشط له.
 * - الإصدار بصيغة semver صارمة (Semver::parse) — لا نصوص اعتباطية.
 * - تفرد (product_id, component_id, version) — يتحقق أيضاً عند component_id
 *   عبر فهرس فريد، والفحص هنا يغطي رسالة الخطأ الموحدة (ADR-024).
 * - checksum_sha256 إلزامي مع download_url (بند M9: checksum إذا توزعت ملفات) —
 *   64 hex حصراً. v1 لا دفع ملفات من SCC — download_url بيانات وصفية فقط.
 * الإصدار يُنشأ draft دائماً — النشر انتقال منفصل موثق (PublishReleaseAction).
 */
final class CreateReleaseAction
{
    public function __invoke(
        User $actor,
        string $productId,
        string $componentId,
        string $version,
        string $channel,
        ?string $notes,
        bool $isMandatory,
        ?string $mandatoryAfter,
        ?string $downloadUrl,
        ?string $checksum,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Release {
        /** @var Product|null $product */
        $product = Product::query()->find($productId);

        if ($product === null || $product->status !== 'active') {
            throw ValidationException::withMessages([
                'product_id' => __('releases.product_not_active'),
            ]);
        }

        /** @var ProductComponent|null $component */
        $component = ProductComponent::query()->find($componentId);

        if ($component === null || $component->product_id !== $product->getKey()) {
            throw ValidationException::withMessages([
                'component_id' => __('releases.component_not_in_product'),
            ]);
        }

        if ($component->status !== 'active') {
            throw ValidationException::withMessages([
                'component_id' => __('releases.component_not_active'),
            ]);
        }

        if (! in_array($channel, Release::CHANNELS, true)) {
            throw ValidationException::withMessages([
                'channel' => __('releases.invalid_channel'),
            ]);
        }

        if (Semver::parse($version) === null) {
            throw ValidationException::withMessages([
                'version' => __('releases.invalid_version'),
            ]);
        }

        $downloadUrl = $downloadUrl !== null && $downloadUrl !== '' ? $downloadUrl : null;
        $checksum = $checksum !== null && strtolower(trim($checksum)) !== '' ? strtolower(trim($checksum)) : null;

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

        $mandatoryAfter = $mandatoryAfter !== null && $mandatoryAfter !== '' ? $mandatoryAfter : null;

        if ($mandatoryAfter !== null && ! $isMandatory) {
            throw ValidationException::withMessages([
                'mandatory_after' => __('releases.mandatory_after_requires_mandatory'),
            ]);
        }

        $duplicate = Release::query()
            ->where('product_id', $product->getKey())
            ->where('component_id', $component->getKey())
            ->where('version', trim($version))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'version' => __('releases.version_exists'),
            ]);
        }

        /** @var Release $release */
        $release = DB::transaction(function () use ($actor, $product, $component, $version, $channel, $notes, $isMandatory, $mandatoryAfter, $downloadUrl, $checksum): Release {
            /** @var Release $release */
            $release = Release::query()->create([
                'product_id' => $product->getKey(),
                'component_id' => $component->getKey(),
                'version' => trim($version),
                'channel' => $channel,
                'notes' => $notes !== '' && $notes !== null ? $notes : null,
                'status' => Release::STATUS_DRAFT,
                'is_mandatory' => $isMandatory,
                'mandatory_after' => $mandatoryAfter,
                'download_url' => $downloadUrl,
                'checksum_sha256' => $checksum,
                'created_by' => $actor->getAuthIdentifier(),
            ]);

            AuditLogger::log('releases.created', Release::class, (string) $release->getKey(), null, [
                'status' => Release::STATUS_DRAFT,
                'version' => $release->version,
                'channel' => $release->channel,
                'is_mandatory' => $release->is_mandatory,
                'has_download_url' => $downloadUrl !== null,
            ], [
                'product_id' => $product->getKey(),
                'component_id' => $component->getKey(),
                'checksum_sha256' => $checksum,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $release;
        });

        return $release->refresh();
    }
}
