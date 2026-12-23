<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceipt extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Payment $payment) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $user): MailMessage
    {
        $l = $user->locale;
        $p = $this->payment->loadMissing('price.plan', 'subscription');

        return (new MailMessage)->subject(__('mail.receipt.subject', ['invoice' => $p->invoice_number], $l))->greeting($user->name)
            ->line(__('mail.receipt.line', ['amount' => Money::format($p->amount_minor, $p->currency), 'plan' => $p->price->plan->name], $l))
            ->line(__('mail.receipt.until', ['date' => $p->subscription->ends_at->toDateString()], $l))
            ->action(__('mail.receipt.button', [], $l), config('cmbd.frontend_url').'/billing/invoice/'.$p->reference);
    }
}
