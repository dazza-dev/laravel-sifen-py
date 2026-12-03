<?php

namespace DazzaDev\LaravelSifenPy\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Daily mail with the SIFEN warnings found by ExpiryWatchJob.
 */
class ExpiryWarnings extends Notification
{
    /**
     * @param  string[]  $warnings
     */
    public function __construct(public array $warnings) {}

    /**
     * Delivery channels.
     *
     * @return string[]
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Mail with one line per warning.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('laravel-sifen-py::notifications.subject'))
            ->line(__('laravel-sifen-py::notifications.intro'));

        foreach ($this->warnings as $warning) {
            $mail->line('- '.$warning);
        }

        return $mail;
    }
}
