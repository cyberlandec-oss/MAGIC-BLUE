import { router, useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import PostApprovalController from '@/actions/App/Http/Controllers/Posts/PostApprovalController';
import { useConfirm } from '@/components/common/confirm-dialog';
import { PLATFORM_LABELS } from '@/components/compose/platform-preview-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { dayjs } from '@/lib/datetime/dayjs';
import type { ApprovalStatus, PlatformName } from '@/types/compose';

import { approvalMeta } from './approval-badge';

type Decision = {
    id: string;
    status: ApprovalStatus;
    name: string;
    comment: string | null;
    created_at: string;
    content: {
        platform: PlatformName;
        account: string | null;
        text: string;
        media_count: number;
    }[];
};

type Approval = {
    status: ApprovalStatus | null;
    url: string | null;
    note: string | null;
    decisions: Decision[];
    can_waive: boolean;
};

type Props = {
    postId: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

const EXPLANATION: Record<ApprovalStatus, string> = {
    pending:
        'Give the link to your client. The post cannot be published until they approve it.',
    approved:
        'You can publish it. If you edit it, you will need to send it again.',
    changes_requested:
        'Edit the post and send it again. The link stays the same.',
    outdated:
        'The post changed after you sent it. Your client will not see it until you send it again.',
};

const FAILED = 'Something went wrong. Try again.';

function DecisionItem({ decision }: { decision: Decision }) {
    return (
        <li className="space-y-1.5 p-3 text-[13px]">
            <div className="flex items-center justify-between gap-2">
                <span className="min-w-0 truncate font-medium">
                    {decision.name}
                </span>
                <Badge variant={approvalMeta[decision.status].variant}>
                    {approvalMeta[decision.status].label}
                </Badge>
            </div>
            {decision.comment && (
                <p className="wrap-anywhere whitespace-pre-wrap">
                    {decision.comment}
                </p>
            )}
            <details className="text-[12px] text-muted-foreground">
                <summary className="cursor-pointer">
                    {dayjs(decision.created_at).format('MMM D, YYYY · h:mm A')}
                    {' · '}
                    <span>See the version they answered</span>
                </summary>
                <ul className="mt-2 space-y-2">
                    {decision.content.map((item, index) => (
                        // oxlint-disable-next-line react/no-array-index-key -- a fixed historical record
                        <li key={index}>
                            <span className="font-medium">
                                {PLATFORM_LABELS[item.platform]} {item.account}
                            </span>
                            {item.media_count > 0 && (
                                <span>
                                    {' '}
                                    ·{' '}
                                    {item.media_count === 1
                                        ? '1 attachment'
                                        : `${item.media_count} attachments`}
                                </span>
                            )}
                            <p className="wrap-anywhere whitespace-pre-wrap">
                                {item.text}
                            </p>
                        </li>
                    ))}
                </ul>
            </details>
        </li>
    );
}

export function ApprovalDialog({ postId, open, onOpenChange }: Props) {
    const http = useHttp<Record<string, never>, Record<string, never>>({});
    const confirm = useConfirm();
    const [copiedText, copy] = useClipboard();
    const [approval, setApproval] = useState<Approval | null>(null);
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | null>(null);

    async function send(method: 'get' | 'post' | 'delete') {
        setError(null);
        http.transform(() => (method === 'post' ? { note: note || null } : {}));
        try {
            const result = (await http[method](
                PostApprovalController.show(postId).url,
                {
                    onError: (errors) =>
                        setError(
                            Object.values(
                                errors as Record<string, string>,
                            )[0] ?? FAILED,
                        ),
                    onHttpException: () => setError(FAILED),
                    onNetworkError: () => setError(FAILED),
                },
            )) as unknown as Approval | undefined;
            if (result && 'decisions' in result) {
                setApproval(result);
                setNote(result.note ?? '');
            }
        } catch {
            // Reported through the callbacks above.
        }
    }

    useEffect(() => {
        if (open) {
            void send('get');
        }
        // oxlint-disable-next-line react-hooks/exhaustive-deps -- load once each time it opens
    }, [open, postId]);

    function close() {
        onOpenChange(false);
        // Refresh the badge shown behind the dialog.
        router.reload({ only: ['post', 'posts'] });
    }

    async function waive() {
        const ok = await confirm({
            title: 'Publish without approval?',
            description:
                'The link stops working and the post can be published without your client’s answer.',
            actionLabel: 'Remove approval',
            destructive: true,
        });
        if (ok) {
            await send('delete');
        }
    }

    const status = approval?.status ?? null;
    const canSend = status !== 'approved' && status !== 'pending';

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        Client approval
                        {status && (
                            <Badge variant={approvalMeta[status].variant}>
                                {approvalMeta[status].label}
                            </Badge>
                        )}
                    </DialogTitle>
                    <DialogDescription>
                        {status
                            ? EXPLANATION[status]
                            : 'Your client opens a private link, without an account, and approves the post or asks for changes. It will not be published until they approve it.'}
                    </DialogDescription>
                </DialogHeader>

                {approval?.url && (
                    <div className="space-y-2">
                        <div className="flex gap-2">
                            <Input
                                readOnly
                                aria-label="Link for your client"
                                value={approval.url}
                                onFocus={(event) => event.target.select()}
                            />
                            <Button
                                variant="outline"
                                onClick={() => void copy(approval.url ?? '')}
                            >
                                {copiedText === approval.url
                                    ? 'Copied'
                                    : 'Copy link'}
                            </Button>
                        </div>
                        <p className="text-[12px] text-muted-foreground">
                            Anyone with this link can answer. Share it only with
                            your client.
                        </p>
                    </div>
                )}

                {approval && canSend && (
                    <div className="space-y-2">
                        <Label htmlFor="approval-note">
                            Message for your client (optional)
                        </Label>
                        <Textarea
                            id="approval-note"
                            rows={2}
                            maxLength={1000}
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                        />
                    </div>
                )}

                {error && (
                    <p role="alert" className="text-[13px] text-destructive">
                        {error}
                    </p>
                )}

                {approval && approval.decisions.length > 0 && (
                    <div className="space-y-2">
                        <p className="text-[12px] font-medium text-muted-foreground">
                            Answers
                        </p>
                        <ul className="divide-y divide-border rounded-lg border border-border">
                            {approval.decisions.map((decision) => (
                                <DecisionItem
                                    key={decision.id}
                                    decision={decision}
                                />
                            ))}
                        </ul>
                    </div>
                )}

                {approval && (canSend || approval.can_waive) && (
                    <div className="flex flex-wrap justify-end gap-2">
                        {status && approval.can_waive && (
                            <Button
                                variant="ghost"
                                disabled={http.processing}
                                onClick={() => void waive()}
                            >
                                Remove approval
                            </Button>
                        )}
                        {canSend && (
                            <Button
                                disabled={http.processing}
                                onClick={() => void send('post')}
                            >
                                {status ? 'Send again' : 'Create client link'}
                            </Button>
                        )}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
