import { Head, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';

import ClientApprovalController from '@/actions/App/Http/Controllers/ClientApprovalController';
import InputError from '@/components/common/input-error';
import {
    PLATFORM_LABELS,
    PlatformPreviewBody,
} from '@/components/compose/platform-preview-panel';
import { approvalMeta } from '@/components/posts/approval-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { collapsePlatformNewlines } from '@/lib/compose/platform-newlines';
import type { PlatformPreview } from '@/lib/compose/platform-preview';
import { dayjs, toUserTz } from '@/lib/datetime/dayjs';
import type {
    ApprovalStatus,
    MediaView,
    PlatformName,
    PostFormat,
} from '@/types/compose';

type Target = {
    platform: PlatformName;
    handle: string | null;
    display_name: string | null;
    avatar_url: string | null;
    format: PostFormat;
    items: {
        text: string;
        media: Pick<MediaView, 'id' | 'url' | 'mime' | 'kind' | 'alt_text'>[];
    }[];
};

type Approval = {
    workspace: string;
    status: ApprovalStatus;
    can_answer: boolean;
    published: boolean;
    note: string | null;
    scheduled_at: string | null;
    timezone: string;
    version: string | null;
    targets: Target[];
    decisions: {
        id: string;
        status: ApprovalStatus;
        name: string;
        comment: string | null;
        created_at: string;
    }[];
};

function toPreview(target: Target): PlatformPreview {
    return {
        platform: target.platform,
        accountName: target.display_name ?? target.handle ?? '',
        accountHandle: target.handle ?? '',
        avatarUrl: target.avatar_url,
        limit: 0,
        autoSplit: false,
        format: target.format,
        discordLabels: {},
        items: target.items.map((item, index) => ({
            id: `${target.platform}-${index}`,
            // The previews invite the author to write when a text is empty; an
            // invisible character keeps that away from the client.
            text:
                collapsePlatformNewlines(item.text, target.platform) ||
                '\u200B',
            media: item.media.map((media, position) => ({
                ...media,
                position,
                duration_seconds: null,
                edit_settings: null,
                source_url: null,
                edit_url: media.url,
                source_edit_url: null,
            })),
            count: 0,
            overLimit: false,
            linkExclusions: [],
        })),
    };
}

function Shell({ children }: { children: ReactNode }) {
    return (
        <div className="min-h-screen bg-muted/40">
            <Head title="Post approval">
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <main className="mx-auto max-w-xl space-y-6 px-4 py-8 sm:py-12">
                {children}
            </main>
        </div>
    );
}

function AnswerForm({
    token,
    approval,
}: {
    token: string;
    approval: Approval;
}) {
    const form = useForm({
        decision: '',
        name: approval.decisions[0]?.name ?? '',
        comment: '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    function answer(decision: 'approved' | 'changes_requested') {
        form.transform((data) => ({
            ...data,
            decision,
            version: approval.version,
        }));
        form.post(ClientApprovalController.store(token).url, {
            preserveScroll: 'errors',
            onSuccess: () => form.setData('comment', ''),
        });
    }

    return (
        <form
            className="space-y-4 rounded-xl border bg-card p-5 shadow-sm"
            onSubmit={(event) => event.preventDefault()}
        >
            <h2 className="text-base font-semibold">
                {approval.status === 'pending'
                    ? 'What do you think?'
                    : 'Did you change your mind?'}
            </h2>
            <div className="space-y-1.5">
                <Label htmlFor="name">Your name</Label>
                <Input
                    id="name"
                    maxLength={80}
                    autoComplete="name"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
                <InputError message={errors.name} />
            </div>
            <div className="space-y-1.5">
                <Label htmlFor="comment">
                    Comment (needed only to ask for changes)
                </Label>
                <Textarea
                    id="comment"
                    rows={3}
                    maxLength={2000}
                    value={form.data.comment}
                    onChange={(event) =>
                        form.setData('comment', event.target.value)
                    }
                />
                <InputError message={errors.comment} />
            </div>
            <InputError message={errors.version} />
            <div className="flex flex-col gap-2 sm:flex-row">
                {approval.status !== 'approved' && (
                    <Button
                        type="button"
                        className="h-11 sm:flex-1"
                        disabled={form.processing}
                        onClick={() => answer('approved')}
                    >
                        Approve
                    </Button>
                )}
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 sm:flex-1"
                    disabled={form.processing}
                    onClick={() => answer('changes_requested')}
                >
                    Ask for changes
                </Button>
            </div>
        </form>
    );
}

const HEADLINE: Record<ApprovalStatus, string> = {
    pending: 'Review this post',
    approved: 'You approved this post',
    changes_requested: 'You asked for changes',
    outdated: 'This post is being updated',
};

export default function ClientApproval({
    token,
    approval,
}: {
    token: string;
    approval: Approval | null;
}) {
    if (approval === null) {
        return (
            <Shell>
                <h1 className="text-2xl font-semibold tracking-tight">
                    This link isn&apos;t available
                </h1>
                <p className="text-muted-foreground">
                    It may have been withdrawn. Ask the person who sent it to
                    you.
                </p>
            </Shell>
        );
    }

    return (
        <Shell>
            <header className="space-y-2">
                <p className="text-sm font-medium wrap-anywhere text-muted-foreground">
                    {approval.workspace}
                </p>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {approval.published
                        ? 'This post has been published'
                        : HEADLINE[approval.status]}
                </h1>
                {approval.status === 'outdated' && (
                    <p className="text-muted-foreground">
                        The team is making changes. They will let you know when
                        it is ready; this link will still work.
                    </p>
                )}
                {approval.status === 'changes_requested' && (
                    <p className="text-muted-foreground">
                        The team has your comment. This link will show the new
                        version when it is ready.
                    </p>
                )}
                {!approval.published && approval.scheduled_at && (
                    <p className="text-muted-foreground">
                        Planned for{' '}
                        {toUserTz(
                            approval.scheduled_at,
                            approval.timezone,
                        ).format('MMM D, YYYY · h:mm A')}{' '}
                        <span>({approval.timezone})</span>
                    </p>
                )}
                {approval.note && approval.status === 'pending' && (
                    <p className="rounded-lg border bg-card p-3 text-sm wrap-anywhere whitespace-pre-wrap">
                        {approval.note}
                    </p>
                )}
            </header>

            {approval.targets.map((target, index) => (
                <section
                    // oxlint-disable-next-line react/no-array-index-key -- one per account, fixed order
                    key={index}
                    className="overflow-hidden rounded-xl border bg-card shadow-sm"
                >
                    <h2 className="border-b px-4 py-2.5 text-sm font-medium wrap-anywhere">
                        {PLATFORM_LABELS[target.platform]}
                        {target.handle && (
                            <span className="text-muted-foreground">
                                {' · '}
                                {target.handle}
                            </span>
                        )}
                    </h2>
                    <PlatformPreviewBody preview={toPreview(target)} />
                </section>
            ))}

            {approval.can_answer && (
                <AnswerForm
                    key={approval.version}
                    token={token}
                    approval={approval}
                />
            )}

            {approval.decisions.length > 0 && (
                <section className="space-y-2">
                    <h2 className="text-sm font-medium text-muted-foreground">
                        Previous answers
                    </h2>
                    <ul className="divide-y rounded-xl border bg-card">
                        {approval.decisions.map((decision) => (
                            <li
                                key={decision.id}
                                className="space-y-1 p-3 text-sm"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="min-w-0 truncate font-medium">
                                        {decision.name}
                                    </span>
                                    <Badge
                                        variant={
                                            approvalMeta[decision.status]
                                                .variant
                                        }
                                    >
                                        {approvalMeta[decision.status].label}
                                    </Badge>
                                </div>
                                {decision.comment && (
                                    <p className="wrap-anywhere whitespace-pre-wrap">
                                        {decision.comment}
                                    </p>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    {dayjs(decision.created_at).format(
                                        'MMM D, YYYY · h:mm A',
                                    )}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </Shell>
    );
}
