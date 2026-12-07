<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginVerificationCodeNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter]
        public string $code,
        public int $expiresInMinutes = 5,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        if (! $notifiable instanceof User) {
            throw new \LogicException('Login verification notifications require a voter account.');
        }

        $mailData = [
            'user' => $notifiable,
            'code' => $this->code,
            'expiresInMinutes' => $this->expiresInMinutes,
        ];

        return (new MailMessage)
            ->subject('ARD-UUTH election portal sign-in code')
            ->view('mail.login-verification', $mailData)
            ->text('mail.login-verification-text', $mailData);
    }
}
