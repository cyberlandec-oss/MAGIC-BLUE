<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\WorkspaceInvitation;
use App\Notifications\Concerns\GatedByPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInviteNotification extends Notification implements ShouldQueue
{
    use GatedByPreferences;
    use Queueable;

    public function __construct(
        private WorkspaceInvitation $invitation,
        private string $plainToken,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return [
            'database' => 'sync',
            'mail' => 'sync',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->gatedVia($notifiable, NotificationType::WorkspaceInvite);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->databasePayload(null, [
            'event' => NotificationType::WorkspaceInvite->value,
            'title' => __('Workspace invitation'),
            'body' => __(':workspace invited you to collaborate.', ['workspace' => $this->invitation->workspace->name]),
            'href' => route('workspace.invitation', $this->plainToken),
            'icon' => 'users',
            'invited_workspace_id' => $this->invitation->workspace_id,
            'invitation_id' => $this->invitation->id,
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('workspace.invitation', $this->plainToken);

        return (new MailMessage)
            ->subject(__('You have been invited to a workspace'))
            ->line(__(':workspace has invited you to collaborate.', ['workspace' => $this->invitation->workspace->name]))
            ->action(__('Accept invitation'), $url)
            ->line(__('This invitation expires on :date.', ['date' => $this->invitation->expires_at->isoFormat('LLLL')]));
    }
}
