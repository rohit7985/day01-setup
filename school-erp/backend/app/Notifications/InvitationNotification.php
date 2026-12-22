<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Identity\Models\UserInvitation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Bilingual: at this point the reader's language is unknown. */
final class InvitationNotification extends Notification
{
    public function __construct(private readonly string $schoolName, public readonly string $token) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        // The token sits after #, so browsers never send it to servers, proxies or referrers.
        $url = config('erp.frontend_url').'/accept-invite#token='.$this->token;
        $params = ['school' => $this->schoolName, 'days' => UserInvitation::VALID_DAYS];

        return (new MailMessage)
            ->subject(__('api.mail.invite.subject', $params, 'en').' / '.__('api.mail.invite.subject', $params, 'hi'))
            ->line(__('api.mail.invite.body', $params, 'en'))
            ->line(__('api.mail.invite.body', $params, 'hi'))
            ->action(__('api.mail.invite.action', [], 'en').' / '.__('api.mail.invite.action', [], 'hi'), $url)
            ->line(__('api.mail.invite.expiry', $params, 'en'))
            ->line(__('api.mail.invite.expiry', $params, 'hi'));
    }
}
