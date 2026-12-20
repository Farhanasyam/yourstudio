<?php

namespace App\Notifications;

use App\Models\CashShift;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** A shift opened offline that did not add up when it was sent: another one was still open, or a wrong clock. */
class OfflineShiftReviewNotification extends Notification
{
    use Queueable;

    public function __construct(public CashShift $shift, public string $issue)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return [
            'title' => 'Shift Offline Perlu Dicek',
            'message' => ($this->shift->user->name ?? 'Kasir') . ': ' . $this->issue,
            'type' => 'offline_shift_review',
            'action_url' => route('shifts.show', $this->shift->id),
            'icon' => 'fa fa-user-clock',
            'color' => 'danger',
            'created_at' => now()->toISOString(),
        ];
    }
}
