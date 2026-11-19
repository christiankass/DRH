<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lien de réinitialisation du mot de passe, dans la langue du compte (FR/EN). */
class ResetPasswordNotification extends Notification
{
    public function __construct(public readonly string $token, public readonly string $email) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('sigrh.auth.password_reset_ttl_minutes');

        return (new MailMessage)
            ->subject(__('mail.reset.subject'))
            ->greeting(__('mail.greeting', ['name' => $notifiable->display_name]))
            ->line(__('mail.reset.intro'))
            ->action(__('mail.reset.action'), self::link('reset-password', $this->token, $this->email, $this->locale ?? app()->getLocale()))
            ->line(__('mail.reset.expiry', ['minutes' => $minutes]))
            ->line(__('mail.reset.ignore'))
            ->salutation(__('mail.salutation'));
    }

    /** Lien vers l'interface web : {frontend}/{langue}/{page}?token=…&email=… */
    public static function link(string $page, string $token, string $email, string $locale): string
    {
        return rtrim(config('sigrh.frontend_url'), '/')."/{$locale}/{$page}?".http_build_query(['token' => $token, 'email' => $email]);
    }
}
