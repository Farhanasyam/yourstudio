<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * A sale that was recorded although something did not add up: an offline sale synced after the
 * stock or price changed, or an online sale over the recorded stock ("Boleh Jual Melebihi Stok").
 */
class OfflineSaleReviewNotification extends Notification
{
    use Queueable;

    public $transaction;
    public $issues;

    public function __construct($transaction, array $issues)
    {
        $this->transaction = $transaction;
        $this->issues = $issues;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return [
            'title' => $this->transaction->is_offline ? 'Transaksi Offline Perlu Dicek' : 'Transaksi Perlu Dicek',
            'message' => "{$this->transaction->transaction_code}: " . implode('; ', $this->issues),
            'type' => 'offline_sale_review',
            'action_url' => route('transaction-history.show', $this->transaction->id),
            'icon' => $this->transaction->is_offline ? 'fa fa-wifi' : 'fa fa-exclamation-triangle',
            'color' => 'danger',
            'transaction_id' => $this->transaction->id,
            'created_at' => now()->toISOString(),
        ];
    }
}
