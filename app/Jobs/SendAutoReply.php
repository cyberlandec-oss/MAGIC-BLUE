<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AutoReplyChannel;
use App\Enums\AutoReplyReason;
use App\Enums\AutoReplyStatus;
use App\Enums\EngagementStatus;
use App\Enums\MessageDirection;
use App\Enums\Platform;
use App\Enums\ReplyStatus;
use App\Enums\SendStatus;
use App\Exceptions\TokenRefreshException;
use App\Models\AutoReplyLog;
use App\Models\ConnectedAccount;
use App\Models\Conversation;
use App\Models\DirectMessage;
use App\Models\PostTargetReply;
use App\Services\AutoReplies\AutoResponder;
use App\Services\AutoReplies\TeamNotifier;
use App\Services\Engagement\EngagementConnectorRegistry;
use App\Services\Messaging\MessageConnectorRegistry;
use App\Services\Publishing\TokenManager;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Str;
use Throwable;

class SendAutoReply implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $maxExceptions = 1;

    public function __construct(public string $logId, public Platform $platform) {}

    /**
     * Waiting for the network's rate limit is not a failed attempt.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new RateLimited("engagement-{$this->platform->value}")];
    }

    public function handle(AutoResponder $responder, EngagementConnectorRegistry $comments, MessageConnectorRegistry $messages, TokenManager $tokens): void
    {
        $log = $this->log();

        if ($log === null || ! in_array($log->status, [AutoReplyStatus::Queued, AutoReplyStatus::Sending], true)) {
            return;
        }

        // An earlier attempt stopped halfway: it may have been published, and
        // answering twice is worse than not answering.
        if ($log->status === AutoReplyStatus::Sending) {
            $this->finish($log, AutoReplyStatus::Failed, AutoReplyReason::Unconfirmed);

            return;
        }

        $account = $log->account()->withoutGlobalScopes()->first();
        $stop = $responder->reasonToStop($log, $account);

        if ($stop !== null || $account === null) {
            $this->finish($log, AutoReplyStatus::Skipped, $stop ?? AutoReplyReason::SwitchedOff);

            return;
        }

        try {
            $credentials = $tokens->fresh($account);
        } catch (TokenRefreshException) {
            $this->finish($log, AutoReplyStatus::Failed, AutoReplyReason::Reconnect);

            return;
        }

        $log->update(['status' => AutoReplyStatus::Sending]);
        $comment = $log->reply()->withoutGlobalScopes()->first();
        $conversation = $log->conversation()->withoutGlobalScopes()->first();
        $text = (string) $log->text;

        if ($log->channel === AutoReplyChannel::Comment && $comment !== null) {
            $result = $comments->for($account->platform)->postReply($account, $comment, $text, $credentials);
            [$status, $detail, $remoteId, $remoteCid] = [$result->status, $result->message, $result->remoteReplyId, $result->remoteCid];
        } elseif ($conversation !== null) {
            $result = $messages->for($account->platform)->sendMessage($account, $conversation, $text, $credentials);
            [$status, $detail, $remoteId, $remoteCid] = [$result->status, $result->excerpt, $result->remoteMessageId, null];
        } else {
            $this->finish($log, AutoReplyStatus::Skipped, AutoReplyReason::AlreadyAnswered);

            return;
        }

        if ($status === EngagementStatus::RateLimited) {
            $log->update(['status' => AutoReplyStatus::Queued]);
            $this->release(600);

            return;
        }

        if ($status !== EngagementStatus::Ok) {
            $this->finish($log, AutoReplyStatus::Failed, match ($status) {
                EngagementStatus::AuthExpired => AutoReplyReason::Reconnect,
                EngagementStatus::Unsupported => AutoReplyReason::Permission,
                default => AutoReplyReason::Network,
            }, $detail);

            return;
        }

        $log->update(['status' => AutoReplyStatus::Sent, 'sent_at' => now()]);
        $remoteId ??= 'pending:'.Str::uuid();

        if ($log->channel === AutoReplyChannel::Comment && $comment !== null) {
            $this->storeComment($account, $comment, $text, $remoteId, $remoteCid);
        } elseif ($conversation !== null) {
            $this->storeMessage($account, $conversation, $text, $remoteId);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $log = $this->log();

        if ($log !== null && in_array($log->status, [AutoReplyStatus::Queued, AutoReplyStatus::Sending], true)) {
            $this->finish($log, AutoReplyStatus::Failed, $log->status === AutoReplyStatus::Sending ? AutoReplyReason::Unconfirmed : AutoReplyReason::Network);
        }
    }

    private function log(): ?AutoReplyLog
    {
        return AutoReplyLog::withoutGlobalScopes()->whereKey($this->logId)->first();
    }

    private function finish(AutoReplyLog $log, AutoReplyStatus $status, AutoReplyReason $reason, ?string $detail = null): void
    {
        $log->update(['status' => $status, 'reason' => $reason, 'detail' => $detail]);

        if ($status === AutoReplyStatus::Failed) {
            app(TeamNotifier::class)->tell($log);
        }
    }

    private function storeComment(ConnectedAccount $account, PostTargetReply $comment, string $text, string $remoteId, ?string $remoteCid): void
    {
        $comment->forceFill(['status' => ReplyStatus::Responded, 'our_reply_remote_id' => $remoteId])->save();

        PostTargetReply::withoutGlobalScopes()->create([
            'workspace_id' => $comment->workspace_id,
            'post_target_id' => $comment->post_target_id,
            'platform' => $comment->platform,
            'remote_reply_id' => $remoteId,
            'remote_cid' => $remoteCid,
            'parent_remote_id' => $comment->remote_reply_id,
            'conversation_remote_id' => $comment->conversationRemoteIdForChild(),
            'author_handle' => $account->handle ?? '',
            'author_name' => $account->display_name,
            'author_avatar_url' => $account->avatar_url,
            'text' => $text,
            'remote_created_at' => now(),
            'read_at' => now(),
            'status' => ReplyStatus::Pending,
            'is_ours' => true,
            'is_automatic' => true,
            'fetched_at' => now(),
        ]);
    }

    private function storeMessage(ConnectedAccount $account, Conversation $conversation, string $text, string $remoteId): void
    {
        DirectMessage::withoutGlobalScopes()->create([
            'workspace_id' => $conversation->workspace_id,
            'conversation_id' => $conversation->id,
            'remote_message_id' => $remoteId,
            'direction' => MessageDirection::Outbound,
            'author_remote_id' => $account->remote_account_id,
            'text' => $text,
            'attachments' => [],
            'remote_created_at' => now(),
            'is_ours' => true,
            'is_automatic' => true,
            'send_status' => SendStatus::Sent,
            'our_remote_id' => $remoteId,
        ]);
    }
}
