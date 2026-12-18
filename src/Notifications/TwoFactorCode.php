<?php

namespace WebtopUs\Admin\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The 6-digit code for the second login step, or for turning it on.
 */
class TwoFactorCode extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('admin::mail.two_factor_subject'))
            ->line(__('admin::mail.two_factor_intro'))
            ->line('**'.$this->code.'**')
            ->line(__('admin::mail.two_factor_expire', ['count' => $this->minutes]))
            ->line(__('admin::mail.two_factor_outro'));
    }
}
