<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $user): MailMessage
    {
        $l = $user->locale;
        $url = config('cmbd.frontend_url').'/reset-password?'.http_build_query(['token' => $this->token, 'email' => $user->email]);

        return (new MailMessage)->subject(__('mail.reset.subject', [], $l))->greeting($user->name)
            ->line(__('mail.reset.line', [], $l))->action(__('mail.reset.button', [], $l), $url)->line(__('mail.reset.ignore', [], $l));
    }
}
