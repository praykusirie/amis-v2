<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The one email of an activation: a single-use link. No password, no pupil names. */
class PortalInviteNotification extends Notification
{
    public function __construct(private string $url, private int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Open your school parent portal account')
            ->greeting('Hello,')
            ->line('The school has invited you to the parent portal. Use the button to choose your own password.')
            ->action('Open my account', $this->url)
            ->line("The link works once and expires in {$this->days} days. If you were not expecting it, ignore this message.");
    }
}
