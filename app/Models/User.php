<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Models\Tenancy\TenantUser;

/** The authentication model (config auth.providers.users). Email verification: V1 phase 3. */
class User extends Authenticatable implements \Illuminate\Contracts\Auth\MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $table = 'sys_users';

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'password',
        'status',
        'is_platform_admin',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantUser::class, 'user_id');
    }

    public function isPlatformAdmin(): bool
    {
        return (bool) $this->is_platform_admin;
    }
    
    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    /** Decision D-41: the system identity (status "system") is never edited or deleted through the application. */
    protected static function booted(): void
    {
        $refuse = static function ($user): void {
            if ($user->getOriginal('status') === \App\Services\Scheduling\SystemIdentity::STATUS) {
                throw \Illuminate\Validation\ValidationException::withMessages(['user' => 'The system identity used by scheduled tasks cannot be changed.']);
            }
        };
        static::updating($refuse);
        static::deleting($refuse);
    }
}