<?php

namespace App\Models;

use App\Modules\Audit\Traits\Auditable;
use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    /** كاش الصلاحيات الفعالة على مستوى النسخة — يُنظّف في refresh() (انظر permissionNames). */
    private ?Collection $effectivePermissionNames = null;

    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'timezone',
        'two_factor_secret',
        'two_factor_enabled_at',
        'two_factor_recovery_codes',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'last_totp_step',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'locked_until' => 'datetime',
            'two_factor_enabled_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
        ];
    }

    /**
     * حقول تُستثنى دائماً من سجل التدقيق.
     * - الأسرار: لا تُسجَّل أبداً.
     * - عدّادات الدخول: أحداثها تُسجَّل صراحةً بأفعال auth.login.* حتى لا تُكرَّر كسجلات updated.
     */
    public function auditExcludedFields(): array
    {
        return [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'last_totp_step',
            'failed_login_count',
            'locked_until',
            'last_login_at',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user');
    }

    public function roleNames(): Collection
    {
        return $this->roles->pluck('name');
    }

    public function hasRole(string $name): bool
    {
        return $this->roleNames()->contains($name);
    }

    /**
     * أسماء الصلاحيات الفعالة: عبر الأدوار + الصلاحيات المباشرة.
     * محمّلة مرة واحدة لكل نسخة نموذج (Memoized على مستوى النسخة).
     */
    public function permissionNames(): Collection
    {
        // كاش على مستوى النسخة (لا static عبر الكائنات): spl_object_id يُعاد استخدامه
        // بعد تحرير كائنات سابقة، فتُلوّث مصفوفة static صلاحيات مستخدم آخر — خلل كامن
        // من M1 ظهر عمليًا مع حجم اختبارات M3. لا استعلامات إضافية بعد التحميل الأول
        // لأن loadMissing يتخطى العلاقات المحمّلة مسبقًا.
        if ($this->effectivePermissionNames === null) {
            $this->loadMissing('roles.permissions', 'permissions');
            $this->effectivePermissionNames = $this->roles
                ->flatMap(fn (Role $role) => $role->permissions)
                ->pluck('name')
                ->merge($this->permissions->pluck('name'))
                ->unique()
                ->values();
        }

        return $this->effectivePermissionNames;
    }

    public function refresh($with = [], ?callable $callback = null)
    {
        $this->effectivePermissionNames = null;

        return parent::refresh($with, $callback);
    }

    public function hasPermission(string $name): bool
    {
        return $this->permissionNames()->contains($name);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_enabled_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * هل دور المستخدم من الأدوار الحساسة المفروض عليها 2FA؟
     */
    public function requiresTwoFactor(): bool
    {
        $forced = (array) config('scc.iam.force_2fa_roles', []);

        return $this->roleNames()->intersect($forced)->isNotEmpty();
    }
}
