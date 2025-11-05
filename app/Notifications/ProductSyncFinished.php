<?php

namespace App\Notifications;

use App\Models\SyncLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProductSyncFinished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SyncLog $log)
    {
        $this->onQueue(config('productsync.queues.mail'));
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $log = $this->log->fresh();
        return (new MailMessage)
            ->subject('Product sync ' . $log->status)
            ->greeting('Hello')
            ->line('Source: ' . $log->source)
            ->line("Fetched: {$log->fetched}")
            ->line("Created: {$log->created}")
            ->line("Updated: {$log->updated}")
            ->line("Skipped: {$log->skipped}")
            ->line("Failed: {$log->failed}")
            ->line('Batch ID: ' . ($log->batch_id ?? 'N/A'))
            ->line('Notes: ' . ($log->notes ?? 'N/A'))
            ->line('Completed at: ' . $log->updated_at);
    }
}
