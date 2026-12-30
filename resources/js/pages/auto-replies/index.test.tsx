import type * as Inertia from '@inertiajs/react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import type { Account, LogEntry, Rule } from './types';

const { router } = vi.hoisted(() => ({
    router: { put: vi.fn(), post: vi.fn(), delete: vi.fn() },
}));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof Inertia>()),
    Head: () => null,
    router,
}));

const { default: AutoReplies } = await import('./index');

const account: Account = {
    id: 'a1',
    platform: 'facebook',
    name: 'Mi Tienda',
    disabled: false,
    comments: false,
    messages: false,
    can_comments: true,
    can_messages: false,
};

const rule: Rule = {
    id: 'r1',
    name: 'Prices',
    channel: null,
    keywords: ['precio'],
    texts: ['Hola {name}'],
    enabled: true,
};

const held: LogEntry = {
    id: 'l1',
    platform: 'facebook',
    channel: 'comment',
    account: 'Mi Tienda',
    person: 'Juan',
    incoming: 'Es una estafa',
    text: null,
    rule: null,
    status: 'held',
    reason: 'delicate',
    detail: null,
    at: '2027-01-05T10:00:00Z',
};

function show(props: Partial<Parameters<typeof AutoReplies>[0]> = {}) {
    render(
        <AutoReplies
            setting={{
                enabled: true,
                website_url: null,
                whatsapp_number: '593999',
                whatsapp_message: null,
                delicate_words: ['queja'],
            }}
            accounts={[account]}
            rules={[rule]}
            summary={{
                days: 30,
                sent: 3,
                held: 1,
                website: null,
                whatsapp: 2,
            }}
            log={[held]}
            countsClicks
            canManage
            {...props}
        />,
    );
}

describe('automatic replies', () => {
    afterEach(() => {
        cleanup();
        vi.clearAllMocks();
    });

    it('says what is missing and lets an account answer by itself', () => {
        show();

        expect(
            screen.getByText(
                'Choose below which accounts answer by themselves.',
            ),
        ).toBeInTheDocument();
        fireEvent.click(screen.getByRole('switch', { name: 'Comments' }));
        expect(router.put).toHaveBeenCalledWith(
            '/auto-replies/accounts/a1',
            { channel: 'comment', enabled: true },
            expect.anything(),
        );
        expect(
            screen.getByRole('switch', { name: 'Private messages' }),
        ).toHaveAttribute('aria-disabled', 'true');
    });

    it('stops everything with one switch', () => {
        show();
        fireEvent.click(
            screen.getByRole('switch', { name: 'Automatic replies' }),
        );
        expect(router.put).toHaveBeenCalledWith(
            '/auto-replies/power',
            { enabled: false },
            expect.anything(),
        );
    });

    it('explains why something was left to a person', () => {
        show();
        expect(screen.getByText('It has a delicate word.')).toBeInTheDocument();
        expect(screen.getByText('Answer in the inbox')).toHaveAttribute(
            'href',
            '/engagement',
        );
    });

    it('offers examples to start and nothing to members', () => {
        show({ rules: [] });
        fireEvent.click(
            screen.getByRole('button', { name: 'Start with examples' }),
        );
        expect(router.post).toHaveBeenCalled();
        cleanup();

        show({ rules: [], canManage: false });
        expect(
            screen.queryByRole('button', { name: 'Start with examples' }),
        ).toBeNull();
    });
});
