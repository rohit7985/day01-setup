<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Encrypted on the queue because it carries the plain reset token. */
final class ResetPasswordNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $url = config('erp.frontend_url').'/reset-password#token='.$this->token.'&email='.rawurlencode($user->email);
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject(__('api.mail.reset.subject', [], $user->locale))
            ->line(__('api.mail.reset.body', [], $user->locale))
            ->action(__('api.mail.reset.action', [], $user->locale), $url)
            ->line(__('api.mail.reset.expiry', ['minutes' => $minutes], $user->locale));
    }
}
