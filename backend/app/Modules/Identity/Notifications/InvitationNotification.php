<?php

namespace App\Modules\Identity\Notifications;

use App\Modules\Core\I18n\I18nText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation d'un compte créé par un administrateur : choix du premier mot de passe. */
class InvitationNotification extends Notification
{
    public function __construct(
        public readonly string $token,
        public readonly string $email,
        /** @var array{fr?: string, en?: string} */
        public readonly array $organizationName,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = intdiv(config('sigrh.auth.invitation_ttl_minutes'), 60 * 24);
        $organization = I18nText::resolve($this->organizationName) ?? '';

        return (new MailMessage)
            ->subject(__('mail.invitation.subject', ['organization' => $organization]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->display_name]))
            ->line(__('mail.invitation.intro', ['organization' => $organization]))
            ->action(__('mail.invitation.action'), ResetPasswordNotification::link('reset-password', $this->token, $this->email, $this->locale ?? app()->getLocale()))
            ->line(__('mail.invitation.expiry', ['days' => max($days, 1)]))
            ->salutation(__('mail.salutation'));
    }
}
