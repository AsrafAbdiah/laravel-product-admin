<?php

namespace App\Notifications;

use App\Models\Team;
use App\Support\Markdown;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone that a shop was handed over to them.
 */
class OwnershipReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** The person or shop was deleted before this was sent: drop it, don't keep a failed job. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Team $team, public string $previousOwner) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("You now own {$this->team->name} on BandarOS")
            ->greeting('Hello '.Markdown::escape($notifiable->name).',')
            ->line(Markdown::escape($this->previousOwner).' handed **'.Markdown::escape($this->team->name).'** over to you. You can now choose its plan, hand it over or delete it.')
            ->action('Open the shop', $this->id ? route('notifications.show', $this->id) : route('team.show'));
    }

    /**
     * Doesn't name the previous owner: this is stored, and would outlive
     * their account if they delete it.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'ownership_received',
            'team_id' => $this->team->id,
            'title' => "You now own {$this->team->name}",
            'body' => 'You can choose its plan, hand it over or delete it.',
            'url' => route('team.show', absolute: false),
        ];
    }
}
