<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\ApprovalStatus;
use App\Enums\NotificationType;
use App\Models\Post;
use App\Models\PostApprovalDecision;
use App\Notifications\Concerns\GatedByPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ClientDecisionNotification extends Notification implements ShouldQueue
{
    use GatedByPreferences;
    use Queueable;

    public function __construct(private PostApprovalDecision $decision)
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
        $post = $this->post();

        return $this->databasePayload($post->workspace_id, [
            'event' => NotificationType::ClientApproval->value,
            'title' => $this->title(),
            'body' => $this->decision->comment ?? $post->excerpt(),
            'href' => route('posts.show', $post),
            'icon' => 'check',
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $post = $this->post();
        $mail = (new MailMessage)->subject($this->title())->line($this->title())->line('"'.$post->excerpt().'"');

        if ($this->decision->comment !== null) {
            $mail->line(__('Comment: :comment', ['comment' => $this->decision->comment]));
        }

        return $mail->action(__('View post'), route('posts.show', $post));
    }

    private function title(): string
    {
        return $this->decision->status === ApprovalStatus::Approved
            ? __(':name approved a post', ['name' => $this->decision->name])
            : __(':name asked for changes to a post', ['name' => $this->decision->name]);
    }

    private function post(): Post
    {
        return Post::query()->withoutGlobalScopes()->findOrFail($this->decision->approval()->firstOrFail()->post_id);
    }
}
