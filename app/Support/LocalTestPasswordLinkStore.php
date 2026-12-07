<?php

namespace App\Support;

use App\Models\TestUserTemporaryLink;
use App\Models\User;
use Illuminate\Support\Str;

class LocalTestPasswordLinkStore
{
    private const TEST_EMAILS = [
        'voter1@example.test',
        'voter2@example.test',
        'voter3@example.test',
        'voter4@example.test',
        'voter5@example.test',
        'voter6@example.test',
        'voter7@example.test',
    ];

    public function capture(User $user, string $token): bool
    {
        if (! $this->isLocalTestAccount($user)) {
            return false;
        }

        $email = Str::lower($user->getEmailForPasswordReset());
        TestUserTemporaryLink::query()->updateOrCreate(
            ['email' => $email],
            [
                'temporary_link' => route('password.reset', [
                    'token' => $token,
                    'email' => $email,
                ]),
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes((int) config('auth.passwords.users.expire')),
                'used_at' => null,
            ],
        );

        return true;
    }

    public function markUsed(User $user, string $token): void
    {
        if (! $this->isLocalTestAccount($user)) {
            return;
        }

        TestUserTemporaryLink::query()
            ->where('email', Str::lower($user->getEmailForPasswordReset()))
            ->where('token_hash', hash('sha256', $token))
            ->update([
                'temporary_link' => null,
                'used_at' => now(),
            ]);
    }

    public function isLocalTestAccount(User $user): bool
    {
        return config('app.env') === 'local'
            && in_array(Str::lower($user->email), self::TEST_EMAILS, true);
    }
}
