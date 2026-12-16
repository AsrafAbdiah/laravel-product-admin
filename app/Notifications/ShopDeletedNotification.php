<?php

namespace App\Notifications;

use App\Support\Markdown;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the other members that their shop is gone. Only the name is passed:
 * the shop itself no longer exists when this is sent.
 */
class ShopDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** The person or shop was deleted before this was sent: drop it, don't keep a failed job. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public string $shopName) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->shopName} was deleted")
            ->greeting('Hello '.Markdown::escape($notifiable->name).',')
            ->line('The owner of **'.Markdown::escape($this->shopName).'** deleted the shop on BandarOS, with all of its products and records.')
            ->line('Your own account is still open, and any other shops you belong to are not affected.');
    }
}
