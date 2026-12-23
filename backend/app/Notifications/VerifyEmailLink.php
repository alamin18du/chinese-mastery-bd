<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerifyEmailLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(object $user): string
    {
        $signed = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);

        return config('cmbd.frontend_url').'/verify-email?link='.urlencode($signed);
    }

    public function toMail(object $user): MailMessage
    {
        $l = $user->locale;

        return (new MailMessage)->subject(__('mail.verify.subject', [], $l))->greeting($user->name)
            ->line(__('mail.verify.line', [], $l))->action(__('mail.verify.button', [], $l), $this->url($user))
            ->line(__('mail.verify.ignore', [], $l));
    }
}
