<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminVerificationCodeNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter]
        public string $code,
        public string $purpose,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('ARD-UUTH administrator verification code')
            ->greeting('Administrator verification')
            ->line('Your '.$this->purpose.' verification code is:')
            ->line($this->code)
            ->line('This code expires in 10 minutes. Never share it with anyone.')
            ->line('If you did not request this code, ignore this message and contact the election administrator.');
    }
}
