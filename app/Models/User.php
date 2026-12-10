<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\PasswordResetLinkNotification;
use App\Support\LocalTestPasswordLinkStore;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['first_name', 'last_name', 'email', 'password', 'member_id', 'specialty', 'role', 'must_change_password', 'temporary_password_expires_at', 'password_changed_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Voter categories. The category is set only by the server (the voter
     * register import or an administrator), never from a voter's request, so
     * it is deliberately not mass assignable.
     *
     * @var array<string, string>
     */
    public const MEMBER_TYPES = [
        'member' => 'Member',
        'house_officer' => 'House Officer',
    ];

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
        ];
    }

    public function setFirstNameAttribute(string $value): void
    {
        $this->attributes['first_name'] = trim((string) preg_replace('/^\s*Dr\.?\s*/i', '', $value));
    }

    public function memberTypeLabel(): ?string
    {
        return self::MEMBER_TYPES[$this->member_type] ?? null;
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if (app(LocalTestPasswordLinkStore::class)->capture($this, $token)) {
            return;
        }

        $this->notify(new PasswordResetLinkNotification($token));
    }

    public function participations(): HasMany
    {
        return $this->hasMany(Participation::class);
    }

    public function electorEntries(): HasMany
    {
        return $this->hasMany(ElectorEntry::class);
    }

    public function hasSubmittedBallotFor(Election $election): bool
    {
        return $this->participations()
            ->where('election_id', $election->getKey())
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->exists();
    }
}
