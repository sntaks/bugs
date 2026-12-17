<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PayoutBudgetThresholdNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const WARNING = 'warning';

    public const REACHED = 'reached';

    public function __construct(
        public string $threshold,
        public float $cap,
        public float $spent,
    ) {}

    /**
     * Budget alerts always go out on both channels; they are not optional.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->subject())
            ->line('Credited so far: KES '.number_format($this->spent, 2).' of KES '.number_format($this->cap, 2).'.');

        if ($this->threshold === self::REACHED) {
            $mail->line('Game payouts and bug rewards are no longer being credited. Raise the cap to resume them.');
        } else {
            $mail->line('Remaining: KES '.number_format(max(0, $this->cap - $this->spent), 2).'.');
        }

        return $mail->action('View Dashboard', url('/console'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'payout_budget',
            'threshold' => $this->threshold,
            'cap' => $this->cap,
            'spent' => $this->spent,
        ];
    }

    private function subject(): string
    {
        return $this->threshold === self::REACHED
            ? 'Payout budget reached — credits stopped'
            : 'Payout budget 80% used';
    }
}
