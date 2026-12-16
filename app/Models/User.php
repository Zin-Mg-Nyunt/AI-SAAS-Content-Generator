<?php

namespace App\Models;

use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\EmailChangeRequest;
use App\Domain\Identity\Models\LoginEvent;
use App\Domain\Identity\Models\SocialAccount;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email null once the account is deleted (tombstone)
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property UserRole $role
 * @property UserStatus $status
 * @property string $theme
 * @property Carbon|null $suspended_until
 * @property bool $suspended_permanently
 * @property bool $signup_bonus_eligible
 * @property Carbon|null $signup_bonus_granted_at
 * @property Carbon|null $deleted_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'signup_bonus_eligible', 'signup_bonus_granted_at', 'deleted_at'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Same defaults as the database, so a new model is complete without a re-read.
     * None of these are mass assignable.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'user',
        'status' => 'active',
        'theme' => 'system',
        'suspended_permanently' => false,
        'signup_bonus_eligible' => true,
    ];

    /**
     * Every account has a wallet from the moment it exists (HLD B1.1, C2), whichever path
     * created it: registration, Google, app:create-superadmin or a factory.
     */
    protected static function booted(): void
    {
        static::created(function (User $user): void {
            $user->wallet()->create();
        });
    }

    /**
     * @return HasOne<Wallet, $this>
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<CreditTransaction, $this>
     */
    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    /**
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * @return HasOne<EmailChangeRequest, $this>
     */
    public function emailChangeRequest(): HasOne
    {
        return $this->hasOne(EmailChangeRequest::class);
    }

    /**
     * @return HasMany<LoginEvent, $this>
     */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(LoginEvent::class);
    }

    /**
     * @return HasMany<Generation, $this>
     */
    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    /**
     * @return HasMany<CustomTone, $this>
     */
    public function customTones(): HasMany
    {
        return $this->hasMany(CustomTone::class);
    }

    /** The only privileged role (HLD A2, D-039). */
    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    /** HLD A5: "Account suspended until {date}" or "Account suspended". */
    public function suspensionMessage(): string
    {
        return $this->suspended_permanently || $this->suspended_until === null
            ? 'Account suspended.'
            : 'Account suspended until '.$this->suspended_until->format('j M Y').'.';
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * A used recovery code is removed, not replaced by an unseen new one as Fortify does, so each
     * code works once and Settings → Two-Factor can show how many are left (HLD A5, U6).
     *
     * @param  string  $code
     */
    public function replaceRecoveryCode($code): void
    {
        $remaining = array_values(array_filter(
            $this->recoveryCodes(),
            fn (string $stored): bool => ! hash_equals($stored, $code),
        ));

        $this->forceFill(['two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode($remaining))])->save();

        RecoveryCodeReplaced::dispatch($this, $code);
    }

    /** An elapsed temporary suspension no longer counts (HLD B5.4). */
    public function isSuspended(): bool
    {
        return $this->suspended_permanently || (bool) $this->suspended_until?->isFuture();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'suspended_until' => 'datetime',
            'suspended_permanently' => 'boolean',
            'signup_bonus_eligible' => 'boolean',
            'signup_bonus_granted_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
