<?php

namespace WebtopUs\Admin\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

class VerifyAdminEmail extends VerifyEmail
{
    /**
     * Build the email from the package's own translations.
     *
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(__('admin::mail.verify_subject'))
            ->line(__('admin::mail.verify_intro'))
            ->action(__('admin::mail.verify_action'), $url)
            ->line(__('admin::mail.verify_outro'));
    }

    /**
     * Build a signed link to the admin's own verification route.
     *
     * @param  mixed  $notifiable
     */
    protected function verificationUrl($notifiable): string
    {
        return URL::temporarySignedRoute(
            'admin.verification.verify',
            now()->addMinutes(Config::integer('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
        );
    }
}
