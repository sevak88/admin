<?php

namespace WebtopUs\Admin\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetAdminPassword extends ResetPassword
{
    /**
     * Build the email from the package's own translations.
     *
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(__('admin::mail.reset_subject'))
            ->line(__('admin::mail.reset_intro'))
            ->action(__('admin::mail.reset_action'), $url)
            ->line(__('admin::mail.reset_expire', ['count' => (int) config('admin.password_reset.expire', 60)]))
            ->line(__('admin::mail.reset_outro'));
    }

    /**
     * Link to the admin's own reset page, not the host's password.reset route.
     *
     * @param  mixed  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        $email = $notifiable instanceof CanResetPassword ? $notifiable->getEmailForPasswordReset() : '';

        return route('admin.password.reset', ['token' => $this->token, 'email' => $email]);
    }
}
