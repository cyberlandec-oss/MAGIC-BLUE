import { router } from '@inertiajs/react';
import { toast } from 'sonner';

/** Without this, a throttled form submit looks as if nothing happened. */
export function installRateLimitToast(): void {
    router.on('httpException', (event) => {
        if (event.detail.response.status !== 429) {
            return;
        }

        event.preventDefault();
        toast.error('Too many requests. Wait a moment and try again.');
    });
}
