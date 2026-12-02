<?php

namespace App\Modules\IAM\DTOs;

use App\Models\User;

/**
 * نتيجة محاولة المصادقة (DTO).
 */
final class AuthenticationResult
{
    private function __construct(
        public readonly string $outcome,
        public readonly ?User $user = null,
    ) {}

    public static function success(User $user): self
    {
        return new self('ok', $user);
    }

    public static function failed(): self
    {
        return new self('failed');
    }

    public static function locked(): self
    {
        return new self('locked');
    }

    public static function disabled(): self
    {
        return new self('disabled');
    }
}
