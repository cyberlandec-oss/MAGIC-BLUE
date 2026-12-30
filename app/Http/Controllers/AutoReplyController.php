<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AutoReplyChannel;
use App\Enums\AutoReplyStatus;
use App\Enums\Platform;
use App\Http\Requests\AutoReplies\StoreAutoReplyRuleRequest;
use App\Http\Requests\AutoReplies\UpdateAutoReplySettingRequest;
use App\Models\AutoReplyLog;
use App\Models\AutoReplyRule;
use App\Models\AutoReplySetting;
use App\Models\ConnectedAccount;
use App\Models\TrackedLink;
use App\Models\TrackedLinkDay;
use App\Services\AutoReplies\AutoResponder;
use App\Services\Links\TrackedLinks;
use App\Support\InstanceSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AutoReplyController extends Controller
{
    private const int DAYS = 30;

    public function index(Request $request, InstanceSettings $instance, TrackedLinks $links): Response
    {
        $this->authorize('viewAny', AutoReplyRule::class);
        $setting = $this->setting($request);

        return Inertia::render('auto-replies/index', [
            'setting' => [
                'enabled' => $setting->enabled_at !== null,
                'website_url' => $setting->website_url,
                'whatsapp_number' => $setting->whatsapp_number,
                'whatsapp_message' => $setting->whatsapp_message,
                'delicate_words' => $setting->delicateWords(),
            ],
            'accounts' => ConnectedAccount::query()
                ->where('workspace_id', $setting->workspace_id)
                ->whereIn('platform', [Platform::Facebook, Platform::Instagram, Platform::LinkedIn])
                ->orderBy('platform')
                ->orderBy('display_name')
                ->get()
                ->map(fn (ConnectedAccount $account): array => [
                    'id' => $account->id,
                    'platform' => $account->platform->value,
                    'name' => $account->display_name ?? $account->handle,
                    'disabled' => $account->isDisabled(),
                    'comments' => $account->autoReplySince(AutoReplyChannel::Comment) !== null,
                    'messages' => $account->autoReplySince(AutoReplyChannel::Message) !== null,
                    'can_comments' => $account->supportsAutoReply(AutoReplyChannel::Comment)
                        && $instance->engagementEnabled()
                        && $instance->engagementPollingEnabled($account->platform),
                    'can_messages' => $account->supportsAutoReply(AutoReplyChannel::Message) && $instance->messagesEnabled(),
                ])->all(),
            'rules' => $this->rules($request)
                ->map(fn (AutoReplyRule $rule): array => [
                    'id' => $rule->id,
                    'name' => $rule->name,
                    'channel' => $rule->channel?->value,
                    'keywords' => $rule->keywords,
                    'texts' => $rule->texts,
                    'enabled' => $rule->enabled,
                ])->all(),
            'summary' => $this->summary($setting->workspace_id),
            'log' => AutoReplyLog::query()
                ->where('workspace_id', $setting->workspace_id)
                ->with(['account', 'rule'])
                ->latest()
                ->latest('id')
                ->limit(50)
                ->get()
                ->map(fn (AutoReplyLog $log): array => [
                    'id' => $log->id,
                    'platform' => $log->platform->value,
                    'channel' => $log->channel->value,
                    'account' => $log->account->display_name ?? $log->account?->handle,
                    'person' => $log->person_name,
                    'incoming' => $log->incoming_text,
                    'text' => $log->text,
                    'rule' => $log->rule?->name,
                    'status' => $log->status->value,
                    'reason' => $log->reason?->value,
                    'detail' => $log->detail,
                    'at' => $log->created_at->toIso8601String(),
                ])->all(),
            'countsClicks' => $links->canShorten(),
            'canManage' => $request->user()->can('create', AutoReplyRule::class),
        ]);
    }

    public function update(UpdateAutoReplySettingRequest $request): RedirectResponse
    {
        $this->setting($request)->fill($request->validated())->save();

        return to_route('auto-replies.index')->with('success', __('Saved.'));
    }

    /**
     * The one switch that stops everything.
     */
    public function power(Request $request): RedirectResponse
    {
        $this->authorize('create', AutoReplyRule::class);
        $enabled = $request->boolean('enabled');
        $setting = $this->setting($request);

        if ($enabled !== ($setting->enabled_at !== null)) {
            $setting->fill(['enabled_at' => $enabled ? now() : null])->save();
        }

        return to_route('auto-replies.index')->with('success', $enabled ? __('Automatic replies are on.') : __('Automatic replies are off.'));
    }

    /**
     * {account} only finds accounts of the current workspace (routes/accounts.php).
     */
    public function account(Request $request, ConnectedAccount $account): RedirectResponse
    {
        $this->authorize('create', AutoReplyRule::class);
        $data = $request->validate([
            'channel' => ['required', Rule::enum(AutoReplyChannel::class)],
            'enabled' => ['required', 'boolean'],
        ]);
        $channel = AutoReplyChannel::from($data['channel']);
        abort_if((bool) $data['enabled'] && ! $account->supportsAutoReply($channel), 422);

        if ((bool) $data['enabled'] !== ($account->getAttribute($channel->sinceColumn()) !== null)) {
            $account->forceFill([$channel->sinceColumn() => $data['enabled'] ? now() : null])->save();
        }

        return to_route('auto-replies.index');
    }

    public function store(StoreAutoReplyRuleRequest $request): RedirectResponse
    {
        AutoReplyRule::query()->create([
            ...$request->validated(),
            'keywords' => $request->validated('keywords', []),
            'workspace_id' => $request->user()->current_workspace_id,
            'position' => (int) $this->rules($request)->max('position') + 1,
        ]);

        return to_route('auto-replies.index')->with('success', __('Reply created.'));
    }

    /**
     * A first set of replies to edit, for those who start from nothing.
     */
    public function starter(Request $request): RedirectResponse
    {
        $this->authorize('create', AutoReplyRule::class);
        $setting = $this->setting($request);

        if ($this->rules($request)->isEmpty()) {
            $where = match (true) {
                filled($setting->website_url) && filled($setting->whatsapp_number) => __('See {website} or write to us on WhatsApp: {whatsapp}'),
                filled($setting->whatsapp_number) => __('Write to us on WhatsApp and a person will help you: {whatsapp}'),
                filled($setting->website_url) => __('You can see everything here: {website}'),
                default => __('Send us a private message and a person will help you.'),
            };

            foreach ([
                [__('Prices'), __('price, how much, cost, quote'), [__('Hi {name}! We will gladly give you the price.'), __('Hello {name}, thanks for your interest! We have the prices ready for you.')]],
                [__('Opening hours'), __('hours, schedule, open, close, address, where are you'), [__('Hi {name}! We will tell you our hours and address.')]],
                [__('Deliveries'), __('delivery, shipping, ship, deliver'), [__('Hi {name}! Ask us about deliveries to your area.')]],
                [__('General reply'), '', [__('Hi {name}, thanks for writing!'), __('Hello {name}! Good to hear from you.')]],
            ] as $position => [$name, $words, $texts]) {
                AutoReplyRule::query()->create([
                    'workspace_id' => $setting->workspace_id,
                    'name' => $name,
                    'keywords' => StoreAutoReplyRuleRequest::words($words),
                    'texts' => array_map(fn (string $text): string => $text.' '.$where, $texts),
                    'position' => $position + 1,
                ]);
            }
        }

        return to_route('auto-replies.index')->with('success', __('We created some replies. Adapt them to your business.'));
    }

    public function updateRule(StoreAutoReplyRuleRequest $request, string $rule): RedirectResponse
    {
        $model = $this->rules($request)->findOrFail($rule);
        $this->authorize('update', $model);
        $model->update([...$request->validated(), 'keywords' => $request->validated('keywords', [])]);

        return to_route('auto-replies.index')->with('success', __('Reply updated.'));
    }

    /**
     * Put a rule before the one above it: the first that fits is used.
     */
    public function moveUp(Request $request, string $rule): RedirectResponse
    {
        $rules = $this->rules($request);
        $model = $rules->findOrFail($rule);
        $this->authorize('update', $model);
        $ids = $rules->modelKeys();
        $index = (int) array_search($model->id, $ids, true);

        if ($index > 0) {
            [$ids[$index - 1], $ids[$index]] = [$ids[$index], $ids[$index - 1]];

            foreach ($ids as $position => $id) {
                AutoReplyRule::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        }

        return to_route('auto-replies.index');
    }

    public function destroy(Request $request, string $rule): RedirectResponse
    {
        $model = $this->rules($request)->findOrFail($rule);
        $this->authorize('delete', $model);
        $model->delete();

        return to_route('auto-replies.index')->with('success', __('Reply deleted.'));
    }

    /**
     * What would be answered, without sending anything.
     */
    public function preview(Request $request, AutoResponder $responder): JsonResponse
    {
        $this->authorize('viewAny', AutoReplyRule::class);
        $data = $request->validate([
            'text' => ['required', 'string', 'max:1000'],
            'platform' => ['required', Rule::in([Platform::Facebook->value, Platform::Instagram->value, Platform::LinkedIn->value])],
            'channel' => ['required', Rule::enum(AutoReplyChannel::class)],
        ]);

        return response()->json($responder->preview(
            $this->setting($request),
            $data['text'],
            Platform::from($data['platform']),
            AutoReplyChannel::from($data['channel']),
        ));
    }

    private function setting(Request $request): AutoReplySetting
    {
        return AutoReplySetting::forWorkspace((string) $request->user()?->current_workspace_id);
    }

    /**
     * @return Collection<int, AutoReplyRule>
     */
    private function rules(Request $request): Collection
    {
        return AutoReplyRule::query()
            ->where('workspace_id', $request->user()?->current_workspace_id)
            ->orderBy('position')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @return array{days: int, sent: int, held: int, website: int|null, whatsapp: int|null}
     */
    private function summary(string $workspaceId): array
    {
        $since = now()->subDays(self::DAYS);
        $counts = AutoReplyLog::query()->where('workspace_id', $workspaceId)->where('created_at', '>=', $since)
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $links = TrackedLink::query()->where('workspace_id', $workspaceId)->whereNotNull('auto_reply')->get(['id', 'auto_reply']);

        $clicks = function (string $kind) use ($links, $since): ?int {
            $ids = $links->where('auto_reply', $kind)->modelKeys();

            // Without counted links there is nothing to measure.
            return $ids === [] ? null : (int) TrackedLinkDay::query()->whereIn('tracked_link_id', $ids)->where('day', '>=', $since->toDateString())->sum('clicks');
        };

        return [
            'days' => self::DAYS,
            'sent' => (int) $counts->get(AutoReplyStatus::Sent->value, 0),
            'held' => (int) $counts->get(AutoReplyStatus::Held->value, 0),
            'website' => $clicks('website'),
            'whatsapp' => $clicks('whatsapp'),
        ];
    }
}
