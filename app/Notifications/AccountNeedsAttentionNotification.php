<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\ConnectedAccount;
use App\Notifications\Concerns\GatedByPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountNeedsAttentionNotification extends Notification implements ShouldQueue
{
    use GatedByPreferences;
    use Queueable;

    public function __construct(
        private ConnectedAccount $account,
        private string $workspaceId,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->gatedVia($notifiable, NotificationType::AccountNeedsAttention);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->databasePayload($this->workspaceId, [
            'event' => NotificationType::AccountNeedsAttention->value,
            'title' => __(':label account needs attention', ['label' => $this->account->platform->label()]),
            'body' => __(':handle needs to be reconnected.', ['handle' => $this->account->handle]),
            'href' => route('accounts.index'),
            'icon' => 'plug',
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('A connected account needs attention'))
            ->line(__(':handle needs to be reconnected to keep publishing.', ['handle' => $this->account->handle]))
            ->action(__('Reconnect account'), route('accounts.index'));
    }
}
