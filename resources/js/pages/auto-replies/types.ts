import type { PlatformName } from '@/types/compose';

export type Channel = 'comment' | 'message';

export type Setting = {
    enabled: boolean;
    website_url: string | null;
    whatsapp_number: string | null;
    whatsapp_message: string | null;
    delicate_words: string[];
};

export type Account = {
    id: string;
    platform: PlatformName;
    name: string;
    disabled: boolean;
    comments: boolean;
    messages: boolean;
    can_comments: boolean;
    can_messages: boolean;
};

export type Rule = {
    id: string;
    name: string;
    channel: Channel | null;
    /** Empty for the general reply. */
    keywords: string[];
    texts: string[];
    enabled: boolean;
};

export type LogEntry = {
    id: string;
    platform: PlatformName;
    channel: Channel;
    account: string | null;
    person: string | null;
    incoming: string;
    text: string | null;
    rule: string | null;
    status: 'queued' | 'sending' | 'sent' | 'failed' | 'held' | 'skipped';
    reason: string | null;
    detail: string | null;
    at: string;
};

export const INPUT =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm';

export const BUTTON =
    'w-fit rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50';

export const SECTION = 'space-y-4 rounded-xl border border-border p-5';
