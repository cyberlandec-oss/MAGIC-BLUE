<?php

declare(strict_types=1);

namespace App\Services\AutoReplies;

use App\Enums\AutoReplyChannel;
use App\Enums\Platform;
use App\Models\AutoReplySetting;
use App\Models\Post;
use App\Models\SalesCampaign;
use App\Services\Links\TrackedLinks;

/**
 * Fills in {name}, {website} and {whatsapp} in the text of an automatic reply.
 */
class ReplyWriter
{
    public const string WEBSITE = '{website}';

    public const string WHATSAPP = '{whatsapp}';

    public function __construct(private readonly TrackedLinks $links) {}

    /**
     * @param  bool  $preview  Show it without creating the links that count clicks.
     */
    public function write(string $template, AutoReplySetting $setting, Platform $platform, AutoReplyChannel $channel, ?string $name, ?Post $post = null, bool $preview = false): string
    {
        $text = str_contains($template, '{name}')
            ? $this->withName($template, $name)
            : $template;

        // Nobody can open a link from an Instagram comment, so it has to be
        // short enough to be read and remembered.
        $plain = $platform === Platform::Instagram && $channel === AutoReplyChannel::Comment;

        $website = (string) $setting->website_url;
        $whatsapp = (string) $setting->whatsappUrl();

        return strtr($text, $plain
            ? [
                self::WEBSITE => (string) preg_replace('~^https?://(?:www\.)?|/$~i', '', $website),
                self::WHATSAPP => $setting->whatsapp_number === null ? '' : '+'.$setting->whatsapp_number,
            ]
            : [
                self::WEBSITE => str_contains($text, self::WEBSITE) ? $this->link($website, 'website', $setting, $platform, $channel, $post, $preview) : '',
                self::WHATSAPP => str_contains($text, self::WHATSAPP) ? $this->link($whatsapp, 'whatsapp', $setting, $platform, $channel, $post, $preview) : '',
            ]);
    }

    private function link(string $url, string $kind, AutoReplySetting $setting, Platform $platform, AutoReplyChannel $channel, ?Post $post, bool $preview): string
    {
        if ($url === '') {
            return '';
        }

        $campaign = $post?->sales_campaign_id === null
            ? null
            : SalesCampaign::withoutGlobalScopes()->whereKey($post->sales_campaign_id)->first();
        $destination = $this->links->tagged($url, $campaign, $platform, $post, 'auto-replies');

        if (! $this->links->canShorten() || $campaign?->track_clicks === false) {
            return $destination;
        }

        if ($preview) {
            return $this->links->shortUrl('xxxxxxxx');
        }

        return $this->links->shortUrl($this->links->link(
            key: implode(':', ['auto', $setting->workspace_id, $platform->value, $channel->value, $post->id ?? '', $kind]),
            url: $url,
            destination: $destination,
            attributes: [
                'workspace_id' => $setting->workspace_id,
                'sales_campaign_id' => $campaign?->id,
                'post_id' => $post?->id,
                'platform' => $platform,
                'auto_reply' => $kind,
            ],
        )->code);
    }

    private function withName(string $template, ?string $name): string
    {
        return $name === null
            ? ltrim((string) preg_replace('/\s*\{name\}/', '', $template), ' ,')
            : str_replace('{name}', $name, $template);
    }
}
