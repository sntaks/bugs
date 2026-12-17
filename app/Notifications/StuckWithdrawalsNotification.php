<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StuckWithdrawalsNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{id: int, amount: string, sent_at: ?string, reason: string}>  $withdrawals
     */
    public function __construct(public array $withdrawals) {}

    /**
     * Stuck money always goes out on both channels.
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
            ->subject(count($this->withdrawals).' withdrawal(s) need checking')
            ->line('M-Pesa has not settled these withdrawals. Check them in the M-Pesa portal, then a Super Admin uses "Resolve Withdrawal" on the transaction to mark each one completed, or failed and refunded.');

        foreach ($this->withdrawals as $withdrawal) {
            $mail->line("• Withdrawal #{$withdrawal['id']}: KES {$withdrawal['amount']}, sent {$withdrawal['sent_at']}. {$withdrawal['reason']}");
        }

        return $mail->action('Open Transactions', url('/console/transactions'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'stuck_withdrawals',
            'withdrawals' => $this->withdrawals,
        ];
    }
}
