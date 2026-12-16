<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $session_token
 * @property Carbon|null $session_last_seen_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'password_reset_requested_at' => 'datetime',
            'password_reset_completed_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'session_last_seen_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'role' => UserRole::class,
        ];
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));

        $this->forceFill([
            'password_reset_requested_at' => now(),
            'password_reset_completed_at' => null,
        ])->save();
    }

    public function recordPasswordChange(string $password, string $changedBy): void
    {
        DB::transaction(function () use ($password, $changedBy): void {
            $requestedAt = $this->password_reset_requested_at;
            $completedAt = $this->password_reset_completed_at;
            if ($requestedAt && $completedAt && $completedAt >= $requestedAt) {
                $requestedAt = null;
            }

            $changedAt = now();
            $this->forceFill([
                'password' => $password,
                'password_reset_completed_at' => $changedAt,
                'password_changed_at' => $changedAt,
                'password_changed_by' => $changedBy,
            ])->save();

            DB::table('password_change_histories')->insert([
                'user_id' => $this->id,
                'requested_at' => $requestedAt,
                'changed_at' => $changedAt,
                'changed_by' => $changedBy,
                'created_at' => $changedAt,
                'updated_at' => $changedAt,
            ]);
        });
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isOperator(): bool
    {
        return $this->role === UserRole::Operator;
    }

    public function isStudent(): bool
    {
        return $this->role === UserRole::Student;
    }
}
