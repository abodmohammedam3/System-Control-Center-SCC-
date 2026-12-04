<?php

namespace App\Connector\Support;

/**
 * أكواد الأخطاء الثابتة لـ Connector API وخريطة حالات HTTP المقابلة
 * (خطة التنفيذ §4.9، مواصفات البناء §7.1/§7.2). القائمة في §7.1 وصفية
 * («منها») — الأكواد الموسومة [+] إضافات موثقة في SCC-ADR-021.
 */
enum ConnectorError: string
{
    case InvalidSignature = 'INVALID_SIGNATURE';
    case CredentialUnusable = 'CREDENTIAL_UNUSABLE'; // [+]
    case ReplayDetected = 'REPLAY_DETECTED';
    case ClockSkew = 'CLOCK_SKEW';
    case MissingHeaders = 'MISSING_HEADERS'; // [+]
    case InstallationSuspended = 'INSTALLATION_SUSPENDED';
    case LicenseExpired = 'LICENSE_EXPIRED';
    case DeviceBlocked = 'DEVICE_BLOCKED';
    case DeviceLimitReached = 'DEVICE_LIMIT_REACHED';
    case FeatureNotEnabled = 'FEATURE_NOT_ENABLED';
    case RateLimited = 'RATE_LIMITED';
    case ValidationError = 'VALIDATION_ERROR'; // [+]
    case NotFound = 'NOT_FOUND'; // [+]
    case IdempotencyConflict = 'IDEMPOTENCY_CONFLICT'; // [+]
    case CommandExpired = 'COMMAND_EXPIRED'; // [+]
    case SessionNotActive = 'SESSION_NOT_ACTIVE'; // [+ M8]
    case SupportScopeNotAllowed = 'SUPPORT_SCOPE_NOT_ALLOWED'; // [+ M8]
    case UpdateReleaseUnknown = 'UPDATE_RELEASE_UNKNOWN'; // [+ M9]
    case UpdateComponentUnknown = 'UPDATE_COMPONENT_UNKNOWN'; // [+ M9]
    case UpdateNotApproved = 'UPDATE_NOT_APPROVED'; // [+ M9]
    case UpdateAlreadyInstalled = 'UPDATE_ALREADY_INSTALLED'; // [+ M9]
    case InternalError = 'INTERNAL_ERROR'; // [+]

    /** حالة HTTP المقابلة للكود — موثقة في OPENAPI.yaml. */
    public function status(): int
    {
        return match ($this) {
            self::InvalidSignature, self::CredentialUnusable => 401,
            self::ClockSkew, self::MissingHeaders => 400,
            self::ReplayDetected, self::IdempotencyConflict, self::CommandExpired, self::SessionNotActive,
            self::UpdateAlreadyInstalled => 409,
            self::InstallationSuspended, self::LicenseExpired, self::DeviceBlocked,
            self::DeviceLimitReached, self::FeatureNotEnabled, self::SupportScopeNotAllowed,
            self::UpdateNotApproved => 403,
            self::RateLimited => 429,
            self::ValidationError => 422,
            self::UpdateReleaseUnknown, self::UpdateComponentUnknown, self::NotFound => 404,
            self::InternalError => 500,
        };
    }
}
