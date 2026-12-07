<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetLinkNotification extends Notification
{
    public function __construct(#[\SensitiveParameter] public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if (! $notifiable instanceof User) {
            throw new \LogicException('Password reset notifications require a user account.');
        }

        $mailData = [
            'user' => $notifiable,
            'resetUrl' => route('password.reset', [
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]),
            'expiresInMinutes' => config('auth.passwords.users.expire'),
        ];

        return (new MailMessage)
            ->subject('ARD-UUTH election portal: Set your password')
            ->view('mail.password-reset', $mailData)
            ->text('mail.password-reset-text', $mailData);
    }
}
