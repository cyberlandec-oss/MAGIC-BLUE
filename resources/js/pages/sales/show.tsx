import { Head, Link } from '@inertiajs/react';

import { StatTile } from '@/components/analytics/stat-tile';
import Heading from '@/components/common/heading';
import { PlatformGlyph } from '@/components/common/platform-glyph';
import { dayjs } from '@/lib/datetime/dayjs';
import { platformLabel } from '@/lib/platforms';
import { postStatusMeta } from '@/lib/posts/status';
import { show as postRoute } from '@/routes/posts';
import { index as salesRoute } from '@/routes/sales';
import type { PlatformName, PostStatus } from '@/types/compose';

import type { Campaign } from './campaign-form';

type Props = {
    report: {
        campaign: Campaign;
        totals: {
            posts: number;
            published: number;
            clicks: number | null;
            interactions: number | null;
            coverage: { measured: number; total: number };
        };
        networks: {
            platform: PlatformName;
            posts: number;
            clicks: number | null;
            interactions: number | null;
        }[];
        links: { url: string; clicks: number }[];
        posts: {
            id: string;
            excerpt: string;
            status: PostStatus;
            published_at: string | null;
            scheduled_at: string | null;
            platforms: PlatformName[];
            clicks: number | null;
            interactions: number | null;
        }[];
    };
    countsClicks: boolean;
};

const value = (n: number | null) => (n === null ? '—' : n.toLocaleString());

export default function CampaignResults({ report, countsClicks }: Props) {
    const { campaign, totals, networks, links, posts } = report;
    const tile = (n: number | null) => ({ value: n, delta: null });

    return (
        <>
            <Head title="Campaign results" />
            <div className="space-y-6 p-4 md:p-6">
                <div translate="no">
                    <Heading title={campaign.name} />
                </div>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatTile
                        label="Link clicks"
                        metric={tile(totals.clicks)}
                        caption="Visits through its short links"
                        deltaLabel=""
                    />
                    <StatTile
                        label="Interactions"
                        metric={tile(totals.interactions)}
                        caption={`${totals.coverage.measured} of ${totals.coverage.total} publications measured`}
                        deltaLabel=""
                    />
                    <StatTile
                        label="Published posts"
                        metric={tile(totals.published)}
                        caption={
                            totals.posts === 1
                                ? '1 post in the campaign'
                                : `${totals.posts} posts in the campaign`
                        }
                        deltaLabel=""
                    />
                    <StatTile
                        label="Leads"
                        metric={tile(campaign.leads_count)}
                        caption="Added by hand to this campaign"
                        deltaLabel=""
                    />
                </div>
                <p className="text-xs text-muted-foreground">
                    Clicks leave out known robots and quick reloads. They are
                    not unique people or sales.
                </p>
                {(!countsClicks || !campaign.track_clicks) && (
                    <p className="rounded-lg border border-border bg-muted/40 p-3 text-sm">
                        {countsClicks
                            ? 'Click counting is off for this campaign. You can turn it on when you edit it.'
                            : 'Clicks are not counted yet: the platform needs a public address first. The links are published marked with the campaign, so Google Analytics can recognize them.'}
                    </p>
                )}

                {networks.length > 0 && (
                    <section className="space-y-3 rounded-xl border border-border p-5">
                        <h2 className="text-lg font-semibold">
                            Results by network
                        </h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="py-2 pr-4 font-medium">
                                            Network
                                        </th>
                                        <th className="py-2 pr-4 text-right font-medium">
                                            Posts
                                        </th>
                                        <th className="py-2 pr-4 text-right font-medium">
                                            Clicks
                                        </th>
                                        <th className="py-2 text-right font-medium">
                                            Interactions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border tabular-nums">
                                    {networks.map((network) => (
                                        <tr key={network.platform}>
                                            <td className="py-2 pr-4">
                                                <span className="inline-flex items-center gap-2">
                                                    <PlatformGlyph
                                                        platform={
                                                            network.platform
                                                        }
                                                        size={13}
                                                    />
                                                    {platformLabel(
                                                        network.platform,
                                                    )}
                                                </span>
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {network.posts}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {value(network.clicks)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {value(network.interactions)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                {links.length > 0 && (
                    <section className="space-y-3 rounded-xl border border-border p-5">
                        <h2 className="text-lg font-semibold">
                            Most visited links
                        </h2>
                        <ul className="divide-y divide-border text-sm">
                            {links.map((link) => (
                                <li
                                    key={link.url}
                                    className="flex items-center justify-between gap-4 py-2"
                                >
                                    <span
                                        className="min-w-0 truncate"
                                        translate="no"
                                    >
                                        {link.url}
                                    </span>
                                    <span className="shrink-0 tabular-nums">
                                        {value(link.clicks)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="space-y-3 rounded-xl border border-border p-5">
                    <h2 className="text-lg font-semibold">Posts</h2>
                    {posts.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No posts yet. Choose this campaign when you create a
                            post.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {posts.map((post) => (
                                <li key={post.id}>
                                    <Link
                                        href={postRoute(post.id)}
                                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 text-sm hover:underline"
                                    >
                                        <span
                                            className="min-w-0 basis-full truncate font-medium sm:flex-1 sm:basis-0"
                                            translate="no"
                                        >
                                            {post.excerpt}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-3 text-xs text-muted-foreground tabular-nums">
                                            <span className="inline-flex gap-1">
                                                {post.platforms.map((name) => (
                                                    <PlatformGlyph
                                                        key={name}
                                                        platform={name}
                                                    />
                                                ))}
                                            </span>
                                            <span>
                                                {
                                                    postStatusMeta[post.status]
                                                        .label
                                                }
                                            </span>
                                            {(post.published_at ??
                                                post.scheduled_at) && (
                                                <span>
                                                    {dayjs(
                                                        post.published_at ??
                                                            post.scheduled_at,
                                                    ).format('MMM D, YYYY')}
                                                </span>
                                            )}
                                            <span>
                                                {`Clicks: ${value(post.clicks)}`}
                                            </span>
                                            <span>
                                                {`Interactions: ${value(post.interactions)}`}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

CampaignResults.layout = {
    breadcrumbs: [
        { title: 'Campaigns and leads', href: salesRoute().url },
        { title: 'Campaign results', href: '#' },
    ],
};
