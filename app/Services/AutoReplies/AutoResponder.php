<?php

declare(strict_types=1);

namespace App\Services\AutoReplies;

use App\Enums\AutoReplyChannel;
use App\Enums\AutoReplyReason;
use App\Enums\AutoReplyStatus;
use App\Enums\MessageDirection;
use App\Enums\Platform;
use App\Enums\ReplyStatus;
use App\Jobs\SendAutoReply;
use App\Models\AutoReplyLog;
use App\Models\AutoReplyRule;
use App\Models\AutoReplySetting;
use App\Models\ConnectedAccount;
use App\Models\Conversation;
use App\Models\DirectMessage;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\PostTargetReply;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * Decides which of the comments and private messages that just arrived get an
 * automatic reply, and which ones have to be read by a person.
 */
class AutoResponder
{
    public function __construct(
        private readonly ReplyWriter $writer,
        private readonly TeamNotifier $team,
    ) {}

    /**
     * @param  list<PostTargetReply>  $comments  the ones just received
     */
    public function comments(PostTarget $target, array $comments): void
    {
        $account = $target->account()->withoutGlobalScopes()->first();

        if ($comments === [] || $account === null) {
            return;
        }

        $setting = AutoReplySetting::forWorkspace($account->workspace_id);
        $since = $this->since($account, $setting, AutoReplyChannel::Comment);

        if ($since === null) {
            return;
        }

        $oldest = Date::now()->subHours(config()->integer('auto-replies.max_age_hours'));
        $comments = PostTargetReply::withoutGlobalScopes()->findMany(array_column($comments, 'id'))
            ->filter(fn (PostTargetReply $comment): bool => $comment->remote_created_at->isAfter($since)
                && $comment->remote_created_at->isAfter($oldest)
                // Answers inside a thread belong to people talking to each other.
                && $comment->conversation_remote_id === $comment->remote_reply_id
                && ! $comment->is_ours
                && ! $this->isOwn($comment, $account)
                && WordMatcher::saysSomething($comment->text));

        // A complaint goes first: whoever complains gets a person, even if they
        // also asked something simple.
        $comments = $comments->sortBy([
            fn (PostTargetReply $a, PostTargetReply $b): int => $this->isDelicate($b->text, $setting) <=> $this->isDelicate($a->text, $setting),
            fn (PostTargetReply $a, PostTargetReply $b): int => $a->remote_created_at <=> $b->remote_created_at,
        ]);

        $post = $target->post()->withoutGlobalScopes()->first();

        foreach ($comments as $comment) {
            $person = Str::lower($comment->author_handle ?: (string) $comment->author_name);

            $this->answer(
                account: $account,
                setting: $setting,
                channel: AutoReplyChannel::Comment,
                claim: 'comment:'.$target->id.':'.($person === '' ? $comment->remote_reply_id : $person),
                text: $comment->text,
                fullName: $comment->author_name,
                name: $this->nameFor($account->platform, $comment->author_handle, $comment->author_name),
                post: $post,
                links: ['post_target_reply_id' => $comment->id],
            );
        }
    }

    /**
     * @param  list<DirectMessage>  $messages  the ones just received
     */
    public function messages(ConnectedAccount $account, Conversation $conversation, array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $setting = AutoReplySetting::forWorkspace($account->workspace_id);
        $since = $this->since($account, $setting, AutoReplyChannel::Message);

        if ($since === null || ! $conversation->canReplyNow()) {
            return;
        }

        $messages = collect($messages)
            ->filter(fn (DirectMessage $message): bool => $message->remote_created_at?->isAfter($since) === true
                && WordMatcher::saysSomething((string) $message->text))
            ->sortBy('remote_created_at')
            ->values();
        $last = $messages->last();

        if ($last === null || $this->conversationIsAttended($conversation)) {
            return;
        }

        $this->answer(
            account: $account,
            setting: $setting,
            channel: AutoReplyChannel::Message,
            claim: 'message:'.$last->id,
            // People split one question into several messages.
            text: $messages->pluck('text')->implode("\n"),
            fullName: $conversation->counterpart_name ?? $conversation->counterpart_handle,
            name: $this->nameFor($account->platform, null, $conversation->counterpart_name),
            post: null,
            links: ['conversation_id' => $conversation->id],
        );
    }

    /**
     * What would be answered to $text, for people to try their rules.
     *
     * @return array{outcome: 'reply'|'delicate'|'none', word: string|null, rule: string|null, text: string|null}
     */
    public function preview(AutoReplySetting $setting, string $text, Platform $platform, AutoReplyChannel $channel): array
    {
        $word = WordMatcher::find($text, $setting->delicateWords());

        if ($word !== null) {
            return ['outcome' => 'delicate', 'word' => $word, 'rule' => null, 'text' => null];
        }

        $rule = WordMatcher::saysSomething($text) ? $this->ruleFor($setting->workspace_id, $channel, $text) : null;

        return [
            'outcome' => $rule === null ? 'none' : 'reply',
            'word' => $rule === null ? null : WordMatcher::find($text, $rule->keywords),
            'rule' => $rule?->name,
            'text' => $rule === null ? null : $this->writer->write($rule->texts[0], $setting, $platform, $channel, 'Ana', preview: true),
        ];
    }

    /**
     * Whether a queued reply still makes sense when its turn comes.
     */
    public function reasonToStop(AutoReplyLog $log, ?ConnectedAccount $account): ?AutoReplyReason
    {
        if ($account === null || $account->isDisabled()
            || $this->since($account, AutoReplySetting::forWorkspace($log->workspace_id), $log->channel) === null) {
            return AutoReplyReason::SwitchedOff;
        }

        if ($log->channel === AutoReplyChannel::Comment) {
            $comment = $log->reply()->withoutGlobalScopes()->first();

            return $comment === null || $comment->status !== ReplyStatus::Pending || $this->commentIsAnswered($comment)
                ? AutoReplyReason::AlreadyAnswered
                : null;
        }

        $conversation = $log->conversation()->withoutGlobalScopes()->first();

        return match (true) {
            $conversation === null, $this->conversationIsAttended($conversation, $log) => AutoReplyReason::AlreadyAnswered,
            ! $conversation->canReplyNow() => AutoReplyReason::WindowClosed,
            default => null,
        };
    }

    /**
     * @param  array{post_target_reply_id?: string, conversation_id?: string}  $links
     */
    private function answer(ConnectedAccount $account, AutoReplySetting $setting, AutoReplyChannel $channel, string $claim, string $text, ?string $fullName, ?string $name, ?Post $post, array $links): void
    {
        $delicate = $this->isDelicate($text, $setting);
        $rule = $delicate ? null : $this->ruleFor($setting->workspace_id, $channel, $text);

        if (! $delicate && $rule === null) {
            return;
        }

        $reason = match (true) {
            $delicate => AutoReplyReason::Delicate,
            $this->overHourlyLimit($account) => AutoReplyReason::HourlyLimit,
            default => null,
        };

        $log = AutoReplyLog::withoutGlobalScopes()->firstOrCreate(['claim_key' => hash('sha256', $claim)], [
            ...$links,
            'workspace_id' => $account->workspace_id,
            'connected_account_id' => $account->id,
            'auto_reply_rule_id' => $rule?->id,
            'platform' => $account->platform,
            'channel' => $channel,
            'person_name' => $fullName,
            'incoming_text' => $text,
            'text' => $reason !== null ? null : $this->writer->write($this->version($rule), $setting, $account->platform, $channel, $name, $post),
            'status' => $reason === null ? AutoReplyStatus::Queued : AutoReplyStatus::Held,
            'reason' => $reason,
        ]);

        if (! $log->wasRecentlyCreated) {
            return;
        }

        if ($reason === null) {
            SendAutoReply::dispatch($log->id, $account->platform)->delay(config()->integer('auto-replies.delay_seconds'));

            return;
        }

        $this->team->tell($log);
    }

    private function since(ConnectedAccount $account, AutoReplySetting $setting, AutoReplyChannel $channel): ?CarbonImmutable
    {
        $since = $account->autoReplySince($channel);

        return $since === null || $setting->enabled_at === null ? null : $since->max($setting->enabled_at);
    }

    private function ruleFor(string $workspaceId, AutoReplyChannel $channel, string $text): ?AutoReplyRule
    {
        $rules = AutoReplyRule::withoutGlobalScopes()
            ->where('workspace_id', $workspaceId)
            ->where('enabled', true)
            ->where(fn ($query) => $query->whereNull('channel')->orWhere('channel', $channel))
            ->orderBy('position')
            ->orderBy('created_at')
            ->get();

        return $rules->first(fn (AutoReplyRule $rule): bool => WordMatcher::find($text, $rule->keywords) !== null)
            ?? $rules->first(fn (AutoReplyRule $rule): bool => $rule->keywords === []);
    }

    /**
     * Take turns between the versions, so replies do not all look the same.
     */
    private function version(AutoReplyRule $rule): string
    {
        $used = AutoReplyLog::withoutGlobalScopes()->where('auto_reply_rule_id', $rule->id)->count();

        return $rule->texts[$used % count($rule->texts)];
    }

    private function isDelicate(string $text, AutoReplySetting $setting): bool
    {
        return WordMatcher::find($text, $setting->delicateWords()) !== null;
    }

    private function overHourlyLimit(ConnectedAccount $account): bool
    {
        return AutoReplyLog::withoutGlobalScopes()
            ->where('connected_account_id', $account->id)
            ->where('status', '!=', AutoReplyStatus::Held)
            ->where('created_at', '>', Date::now()->subHour())
            ->count() >= config()->integer('auto-replies.max_per_hour');
    }

    private function isOwn(PostTargetReply $comment, ConnectedAccount $account): bool
    {
        $own = array_filter([$account->handle, $account->display_name, $account->remote_account_id], filled(...));
        $own = array_map(fn (string $name): string => Str::lower(ltrim($name, '@')), $own);

        return in_array(Str::lower($comment->author_handle), $own, true)
            || in_array(Str::lower((string) $comment->author_name), $own, true);
    }

    private function commentIsAnswered(PostTargetReply $comment): bool
    {
        return PostTargetReply::withoutGlobalScopes()
            ->where('post_target_id', $comment->post_target_id)
            ->where('conversation_remote_id', $comment->remote_reply_id)
            ->where('is_ours', true)
            ->exists();
    }

    /**
     * Whether the team, or an earlier automatic reply, wrote here recently.
     */
    private function conversationIsAttended(Conversation $conversation, ?AutoReplyLog $except = null): bool
    {
        $recent = Date::now()->subHours(config()->integer('auto-replies.conversation_pause_hours'));

        return DirectMessage::withoutGlobalScopes()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Outbound)
            ->where('remote_created_at', '>', $recent)
            ->exists()
            || AutoReplyLog::withoutGlobalScopes()
                ->where('conversation_id', $conversation->id)
                ->where('created_at', '>', $recent)
                ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
                ->exists();
    }

    private function nameFor(Platform $platform, ?string $handle, ?string $fullName): ?string
    {
        if ($platform === Platform::Instagram && filled($handle)) {
            return '@'.$handle;
        }

        $first = Str::before(trim((string) $fullName), ' ');

        return $first === '' ? null : $first;
    }
}
