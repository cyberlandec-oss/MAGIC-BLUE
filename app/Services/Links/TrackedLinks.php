<?php

declare(strict_types=1);

namespace App\Services\Links;

use App\Enums\Platform;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SalesCampaign;
use App\Models\TrackedLink;
use App\Models\TrackedLinkDay;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marks the links of a campaign with where they were published (UTM) and turns
 * them into short links that count clicks.
 */
class TrackedLinks
{
    private const string URL = '~(?<![\w@./-])(?:https?://|www\.|wa\.me/)[^\s<>"\x{00AB}\x{00BB}\x{201C}\x{201D}]+~iu';

    /** Networks turn their own links into quotes and cards: leave them as they are. */
    private const array NETWORK_HOSTS = [
        'x.com', 'twitter.com', 'facebook.com', 'fb.com', 'fb.watch', 'instagram.com', 'linkedin.com',
        'lnkd.in', 'threads.net', 'threads.com', 'bsky.app',
    ];

    /** Chats have no page where a UTM could be read. */
    private const array CHAT_HOSTS = ['wa.me', 'whatsapp.com', 'm.me', 't.me'];

    private const string BOTS = '~bot|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|meta-external|whatsapp/|embedly|curl|wget|guzzle|python|java/|okhttp|go-http|headless|monitor~i';

    /**
     * Whether short links lead anywhere for a visitor on the internet.
     */
    public function canShorten(): bool
    {
        if (filled(config('links.short_url'))) {
            return true;
        }

        $host = strtolower(trim((string) parse_url((string) config('app.url'), PHP_URL_HOST), '[]'));

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.') && ! Str::endsWith($host, ['.localhost', '.local', '.test', '.internal', '.lan']);
    }

    /**
     * The texts to publish, creating the short links they need. Running it again
     * for a retry returns the same links.
     *
     * @return list<string>
     */
    public function publishable(PostTarget $target): array
    {
        return $this->rewrite($target, function (Post $post, SalesCampaign $campaign, string $url) use ($target): string {
            $link = $this->link(
                key: "target:{$target->id}",
                url: $url,
                destination: $this->tagged($url, $campaign, $target->platform, $post),
                attributes: [
                    'workspace_id' => $post->workspace_id,
                    'sales_campaign_id' => $campaign->id,
                    'post_id' => $post->id,
                    'platform' => $target->platform,
                ],
            );

            return $this->shortUrl($link->code);
        });
    }

    /**
     * The same texts without creating anything, to check them against each
     * network's length limit before publishing.
     *
     * @return list<string>
     */
    public function estimate(PostTarget $target): array
    {
        return $this->rewrite($target, fn (): string => $this->shortUrl('00000000'));
    }

    /**
     * A short link for $url. Asking again with the same key and address returns
     * the same link.
     *
     * @param  array{workspace_id: string, sales_campaign_id?: string|null, post_id?: string|null, platform: Platform, auto_reply?: string}  $attributes
     */
    public function link(string $key, string $url, string $destination, array $attributes): TrackedLink
    {
        $dedupeKey = hash('sha256', $key.'|'.$url);

        return TrackedLink::withoutGlobalScopes()->updateOrCreate(
            ['dedupe_key' => $dedupeKey],
            [
                ...$attributes,
                'original_url' => $url,
                'url' => $destination,
                'code' => TrackedLink::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->value('code') ?? Str::random(8),
            ],
        );
    }

    public function shortUrl(string $code): string
    {
        return $this->base().'/l/'.$code;
    }

    /**
     * Count a visit, leaving out robots and quick reloads.
     */
    public function recordClick(TrackedLink $link, Request $request): void
    {
        $agent = (string) $request->userAgent();

        if (! $request->isMethod('GET') || $agent === '' || preg_match(self::BOTS, $agent) === 1) {
            return;
        }

        // Kept only for minutes, and unreadable without the application key.
        $visitor = hash_hmac('sha256', $link->id.'|'.$request->ip().'|'.$agent, (string) config('app.key'));

        if (! Cache::add('link-click:'.$visitor, true, now()->addMinutes(config()->integer('links.repeat_minutes')))) {
            return;
        }

        $workspace = $link->workspace;
        $day = now($workspace->postingSchedule->timezone ?? $workspace->timezone ?? 'UTC')->toDateString();

        DB::transaction(function () use ($link, $day): void {
            TrackedLink::withoutGlobalScopes()->whereKey($link->id)->increment('clicks');
            TrackedLinkDay::query()->upsert(
                [['tracked_link_id' => $link->id, 'day' => $day, 'clicks' => 1]],
                ['tracked_link_id', 'day'],
                ['clicks' => DB::raw('tracked_link_days.clicks + 1')],
            );
        });
    }

    /**
     * $url with the UTM values of the campaign. Those the author wrote win.
     */
    public function tagged(string $url, ?SalesCampaign $campaign, Platform $platform, ?Post $post = null, ?string $fallbackCampaign = null): string
    {
        $absolute = $this->absolute($url);

        if ($this->hostIn($absolute, self::CHAT_HOSTS)) {
            return $absolute;
        }

        $tags = array_filter([
            'utm_source' => $campaign?->utm_source ?: $platform->value,
            'utm_medium' => $campaign?->utm_medium ?: 'social',
            'utm_campaign' => $campaign?->utm_campaign ?: Str::slug((string) ($campaign->name ?? $fallbackCampaign)),
            'utm_term' => $campaign?->utm_term,
            'utm_content' => $campaign?->utm_content ?: ($post !== null ? 'post-'.substr($post->id, -8) : null),
        ], filled(...));

        [$address, $fragment] = array_pad(explode('#', $absolute, 2), 2, null);
        parse_str((string) parse_url($address, PHP_URL_QUERY), $present);
        $query = http_build_query(array_diff_key($tags, $present), '', '&', PHP_QUERY_RFC3986);

        if ($query !== '') {
            $address = rtrim($address, '?&').(str_contains($address, '?') && ! str_ends_with($address, '?') ? '&' : '?').$query;
        }

        return $address.($fragment === null ? '' : '#'.$fragment);
    }

    /**
     * @param  Closure(Post, SalesCampaign, string): string  $shorten
     * @return list<string>
     */
    private function rewrite(PostTarget $target, Closure $shorten): array
    {
        $post = Post::withoutGlobalScopes()->whereKey($target->post_id)->first();
        $campaign = $post?->sales_campaign_id === null
            ? null
            : SalesCampaign::withoutGlobalScopes()->whereKey($post->sales_campaign_id)->first();

        if ($post === null || $campaign === null) {
            return $target->sections;
        }

        $short = $campaign->track_clicks && $this->canShorten();

        // Nobody can click a link in an Instagram caption, so a long address
        // would only get in the way.
        if (! $short && $target->platform === Platform::Instagram) {
            return $target->sections;
        }

        return array_map(fn (string $text): string => $this->replace(
            $text,
            fn (string $url): string => $short
                ? $shorten($post, $campaign, $url)
                : $this->tagged($url, $campaign, $target->platform, $post),
        ), $target->sections);
    }

    /**
     * @param  Closure(string): string  $change
     */
    public function replace(string $text, Closure $change): string
    {
        return (string) preg_replace_callback(self::URL, function (array $match) use ($change): string {
            $url = $this->withoutTrailingPunctuation($match[0]);
            $absolute = $this->absolute($url);

            $skip = parse_url($absolute, PHP_URL_HOST) === null
                || $this->hostIn($absolute, self::NETWORK_HOSTS)
                || str_starts_with($absolute, $this->base().'/l/');

            return ($skip ? $url : $change($url)).substr($match[0], strlen($url));
        }, $text);
    }

    private function withoutTrailingPunctuation(string $url): string
    {
        do {
            $before = $url;
            $url = (string) preg_replace('~[.,;:!?\'*_\x{2026}\x{2019}]+$~u', '', $url);

            // Keep a closing bracket that belongs to the address.
            foreach (['()', '[]', '{}'] as $pair) {
                if (str_ends_with($url, $pair[1]) && substr_count($url, $pair[1]) > substr_count($url, $pair[0])) {
                    $url = substr($url, 0, -1);
                }
            }
        } while ($url !== $before);

        return $url;
    }

    private function absolute(string $url): string
    {
        return match (true) {
            preg_match('~^https?://~i', $url) === 1 => $url,
            str_starts_with(strtolower($url), 'wa.me/') => 'https://'.$url,
            default => 'http://'.$url,
        };
    }

    /**
     * @param  list<string>  $hosts
     */
    private function hostIn(string $url, array $hosts): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return array_any($hosts, fn (string $known): bool => $host === $known || str_ends_with($host, '.'.$known));
    }

    private function base(): string
    {
        return rtrim((string) (config('links.short_url') ?: config('app.url')), '/');
    }
}
