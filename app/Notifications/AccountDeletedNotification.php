<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The last email someone gets, sent to the address the account had.
 */
class AccountDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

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
            ->subject('Your BandarOS account was deleted')
            ->line('As you asked, your account and personal data were deleted, along with any shop that only you used.')
            ->line('Shops you shared with others keep their stock history and activity log, without your name.')
            ->line('We won\'t email you again. You\'re welcome to sign up any time.');
    }
}
