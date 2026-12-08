<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffEmailChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $staffName,
        public readonly string $newEmail,
    ) {}

    /** @return string[] */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your account email address was changed')
            ->greeting("Hello {$this->staffName},")
            ->line('The email address on your AMIS account was changed on '.now()->toFormattedDateString().'.')
            ->line("Your account now uses: {$this->newEmail}")
            ->line('If you did not request this change, please contact your system administrator immediately.');
    }
}
