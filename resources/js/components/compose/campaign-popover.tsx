import { Popover as PopoverPrimitive } from '@base-ui/react/popover';
import { Link, useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import PostCampaignController from '@/actions/App/Http/Controllers/Posts/PostCampaignController';
import { Check, Flag } from '@/components/ui/icons';
import { cn } from '@/lib/utils';
import { index as salesRoute } from '@/routes/sales';
import type { PostCampaign } from '@/types/compose';

type Options = {
    campaigns: PostCampaign[];
    can_create: boolean;
    counts_clicks: boolean;
};

type Props = {
    postId: string | null;
    /** Campaign the post had when the page loaded. */
    initial: PostCampaign | null;
    /** Save the post first when it does not exist yet. */
    onEnsurePost: () => Promise<string | null>;
};

const FAILED = 'Something went wrong. Try again.';

/**
 * Puts the post in a campaign. It saves on its own, apart from the draft, so it
 * also works on posts that can no longer be edited.
 */
export function CampaignPopover({ postId, initial, onEnsurePost }: Props) {
    const http = useHttp<
        { campaign_id: string | null },
        Options & { campaign: PostCampaign | null }
    >({ campaign_id: null });
    const [open, setOpen] = useState(false);
    const [options, setOptions] = useState<Options | null>(null);
    const [campaign, setCampaign] = useState(initial);
    const [error, setError] = useState<string | null>(null);

    // The composer stays mounted when it moves to another post.
    useEffect(() => {
        setCampaign(initial);
        // oxlint-disable-next-line react-hooks/exhaustive-deps -- only the identity of the campaign matters
    }, [initial?.id]);

    const failed = {
        onError: () => setError(FAILED),
        onHttpException: () => setError(FAILED),
        onNetworkError: () => setError(FAILED),
    };

    async function openChange(next: boolean) {
        setOpen(next);
        if (!next) {
            return;
        }
        setError(null);
        try {
            setOptions(
                (await http.get(PostCampaignController.index().url, failed)) ??
                    null,
            );
        } catch {
            // Reported through the callbacks above.
        }
    }

    async function choose(next: PostCampaign | null) {
        setError(null);
        const id = postId ?? (await onEnsurePost());
        if (!id) {
            setError(FAILED);
            return;
        }
        http.transform(() => ({ campaign_id: next?.id ?? null }));
        try {
            const saved = await http.put(
                PostCampaignController.update(id).url,
                failed,
            );
            if (saved) {
                setCampaign(saved.campaign);
                setOpen(false);
            }
        } catch {
            // Reported through the callbacks above.
        }
    }

    return (
        <PopoverPrimitive.Root
            open={open}
            onOpenChange={(next) => void openChange(next)}
        >
            <PopoverPrimitive.Trigger
                render={
                    <button
                        type="button"
                        title="Group this post in a campaign and measure its links"
                        data-active={open || campaign !== null}
                        className={cn(
                            'inline-flex h-8 max-w-44 items-center gap-1.5 rounded-md border border-transparent bg-transparent px-2.5 text-[12px] text-muted-foreground transition-colors sm:h-7',
                            'hover:border-border hover:bg-background hover:text-foreground',
                            'data-[active=true]:border-border data-[active=true]:bg-background data-[active=true]:text-foreground data-[active=true]:shadow-[0_1px_2px_0_rgb(0_0_0/0.04)]',
                        )}
                    />
                }
            >
                <Flag className="size-3.5 shrink-0" aria-hidden="true" />
                {campaign === null ? (
                    <span>Campaign</span>
                ) : (
                    <span className="truncate" translate="no">
                        {campaign.name}
                    </span>
                )}
            </PopoverPrimitive.Trigger>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Positioner
                    align="end"
                    side="top"
                    sideOffset={8}
                    className="isolate z-50"
                >
                    <PopoverPrimitive.Popup className="z-50 w-72 overflow-hidden rounded-2xl bg-popover text-popover-foreground shadow-lg ring-1 ring-foreground/5 outline-hidden dark:ring-foreground/10">
                        <div className="px-4 pt-3 pb-2">
                            <p className="text-[13px] font-medium">Campaign</p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {options?.counts_clicks === false
                                    ? 'Links in this post will say which campaign and network each visit came from. Clicks are not counted here until the platform has a public address.'
                                    : 'Links in this post will count their clicks and say which campaign and network each visit came from.'}
                            </p>
                        </div>
                        <div
                            role="radiogroup"
                            aria-label="Campaign"
                            className="flex max-h-64 flex-col gap-0.5 overflow-y-auto px-1.5 pb-1.5"
                        >
                            {[null, ...(options?.campaigns ?? [])].map(
                                (option) => (
                                    <button
                                        key={option?.id ?? 'none'}
                                        type="button"
                                        role="radio"
                                        aria-checked={
                                            (campaign?.id ?? null) ===
                                            (option?.id ?? null)
                                        }
                                        disabled={http.processing}
                                        onClick={() => void choose(option)}
                                        className="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-[13px] transition-colors hover:bg-muted disabled:opacity-60"
                                    >
                                        {option === null ? (
                                            <span>No campaign</span>
                                        ) : (
                                            <span
                                                className="min-w-0 truncate"
                                                translate="no"
                                            >
                                                {option.name}
                                            </span>
                                        )}
                                        {(campaign?.id ?? null) ===
                                            (option?.id ?? null) && (
                                            <Check
                                                className="size-3.5 shrink-0"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </button>
                                ),
                            )}
                        </div>
                        {error && (
                            <p
                                role="alert"
                                className="px-4 pb-2 text-xs text-destructive"
                            >
                                {error}
                            </p>
                        )}
                        {options?.can_create && (
                            <p className="border-t border-border bg-muted/40 px-4 py-2.5 text-[11px]">
                                <Link
                                    href={salesRoute()}
                                    className="font-medium underline underline-offset-2"
                                >
                                    Create or edit campaigns
                                </Link>
                            </p>
                        )}
                    </PopoverPrimitive.Popup>
                </PopoverPrimitive.Positioner>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
