<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Post;
use App\Notifications\Concerns\GatedByPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApprovalMissingNotification extends Notification implements ShouldQueue
{
    use GatedByPreferences;
    use Queueable;

    public function __construct(private Post $post)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->gatedVia($notifiable, NotificationType::ClientApproval);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->databasePayload($this->post->workspace_id, [
            'event' => NotificationType::ClientApproval->value,
            'title' => __('A post did not go out: client approval is missing'),
            'body' => $this->post->excerpt(),
            'href' => route('posts.show', $this->post),
            'icon' => 'alert-triangle',
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('A post did not go out: client approval is missing'))
            ->line(__('It reached its scheduled time without client approval. Get the approval and pick a new time.'))
            ->line('"'.$this->post->excerpt().'"')
            ->action(__('View post'), route('posts.show', $this->post));
    }
}
