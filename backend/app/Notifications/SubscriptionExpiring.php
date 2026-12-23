<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionExpiring extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Subscription $subscription) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $user): MailMessage
    {
        $l = $user->locale;
        $v = ['plan' => $this->subscription->plan->name, 'date' => $this->subscription->ends_at->toDateString()];

        return (new MailMessage)->subject(__('mail.expiring.subject', $v, $l))->greeting($user->name)
            ->line(__('mail.expiring.line', [], $l))->action(__('mail.expiring.button', [], $l), config('cmbd.frontend_url').'/pricing');
    }
}
