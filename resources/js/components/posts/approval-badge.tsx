import { Badge } from '@/components/ui/badge';
import type { ApprovalStatus, PostStatus } from '@/types/compose';

export const approvalMeta: Record<
    ApprovalStatus,
    { variant: 'info' | 'success' | 'warning'; label: string }
> = {
    pending: { variant: 'info', label: 'Waiting for client' },
    approved: { variant: 'success', label: 'Client approved' },
    changes_requested: { variant: 'warning', label: 'Changes requested' },
    outdated: { variant: 'warning', label: 'Edited, send again' },
};

const HIDDEN_ON: PostStatus[] = ['publishing', 'published', 'partial'];

export function showsApproval(
    status: ApprovalStatus | null | undefined,
    postStatus: PostStatus,
): status is ApprovalStatus {
    return Boolean(status) && !HIDDEN_ON.includes(postStatus);
}

/** Where the post stands with the client; nothing once it is out. */
export function ApprovalBadge({
    status,
    postStatus,
}: {
    status?: ApprovalStatus | null;
    postStatus: PostStatus;
}) {
    if (!showsApproval(status, postStatus)) {
        return null;
    }

    return (
        <Badge variant={approvalMeta[status].variant}>
            {approvalMeta[status].label}
        </Badge>
    );
}
