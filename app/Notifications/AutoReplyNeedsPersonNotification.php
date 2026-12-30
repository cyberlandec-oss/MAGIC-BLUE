<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\AutoReplyChannel;
use App\Enums\AutoReplyReason;
use App\Enums\NotificationType;
use App\Models\AutoReplyLog;
use App\Notifications\Concerns\GatedByPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AutoReplyNeedsPersonNotification extends Notification implements ShouldQueue
{
    use GatedByPreferences;
    use Queueable;

    public function __construct(private AutoReplyLog $log)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->gatedVia($notifiable, NotificationType::AutoReply);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->databasePayload($this->log->workspace_id, [
            'event' => NotificationType::AutoReply->value,
            'title' => $this->title(),
            'body' => $this->log->incoming_text,
            'href' => $this->address(),
            'icon' => 'alert-triangle',
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->title())
            ->line(($this->log->person_name === null ? '' : $this->log->person_name.': ').'"'.$this->log->incoming_text.'"')
            ->action(__('Answer'), url($this->address()));
    }

    private function title(): string
    {
        $values = ['network' => $this->log->platform->label()];

        return match ($this->log->reason) {
            AutoReplyReason::Delicate => $this->log->channel === AutoReplyChannel::Comment
                ? __('A comment on :network needs a person', $values)
                : __('A message on :network needs a person', $values),
            AutoReplyReason::HourlyLimit => __('Automatic replies on :network reached the hourly limit', $values),
            default => __('An automatic reply on :network could not be sent', $values),
        };
    }

    private function address(): string
    {
        return $this->log->channel === AutoReplyChannel::Comment ? '/engagement' : '/messages';
    }
}
