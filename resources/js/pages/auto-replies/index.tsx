import { Form, Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import AutoReplyController from '@/actions/App/Http/Controllers/AutoReplyController';
import { StatTile } from '@/components/analytics/stat-tile';
import Heading from '@/components/common/heading';
import { PlatformGlyph } from '@/components/common/platform-glyph';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import { relativeTime } from '@/lib/inbox/helpers';
import { platformLabel } from '@/lib/platforms';
import { index as autoRepliesRoute } from '@/routes/auto-replies';
import { index as engagementRoute } from '@/routes/engagement';
import { index as messagesRoute } from '@/routes/messages';

import { RuleForm } from './rule-form';
import { TryIt } from './try-it';
import { BUTTON, INPUT, SECTION } from './types';
import type { Account, Channel, LogEntry, Rule, Setting } from './types';

type Props = {
    setting: Setting;
    accounts: Account[];
    rules: Rule[];
    summary: {
        days: number;
        sent: number;
        held: number;
        website: number | null;
        whatsapp: number | null;
    };
    log: LogEntry[];
    countsClicks: boolean;
    canManage: boolean;
};

const STATUS: Record<
    LogEntry['status'],
    {
        label: string;
        variant: 'success' | 'warning' | 'destructive' | 'secondary';
    }
> = {
    queued: { label: 'Waiting', variant: 'secondary' },
    sending: { label: 'Sending', variant: 'secondary' },
    sent: { label: 'Answered', variant: 'success' },
    failed: { label: 'Not sent', variant: 'destructive' },
    held: { label: 'Needs a person', variant: 'warning' },
    skipped: { label: 'Not needed', variant: 'secondary' },
};

const REASON: Record<string, string> = {
    delicate: 'It has a delicate word.',
    hourly_limit: 'The hourly limit of the account was reached.',
    already_answered: 'Somebody had already answered.',
    switched_off: 'Automatic replies were switched off.',
    window_closed: 'More than 24 hours passed since their last message.',
    reconnect: 'The account has to be connected again.',
    permission: 'The network did not allow it.',
    network: 'The network returned an error.',
    unconfirmed: 'It was interrupted. Check on the network if it went out.',
};

function AccountRow({
    account,
    canManage,
}: {
    account: Account;
    canManage: boolean;
}) {
    const [saving, setSaving] = useState(false);

    const toggle = (channel: Channel, enabled: boolean) =>
        router.put(
            AutoReplyController.account(account.id).url,
            { channel, enabled },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    const option = (
        channel: Channel,
        label: string,
        checked: boolean,
        available: boolean,
        unavailable: string,
    ) => (
        <label className="flex items-center gap-2 text-sm">
            <Switch
                checked={checked && available}
                disabled={
                    !canManage || !available || account.disabled || saving
                }
                onCheckedChange={(next) => toggle(channel, next)}
                aria-label={label}
            />
            <span className={available ? '' : 'text-muted-foreground'}>
                {available ? label : unavailable}
            </span>
        </label>
    );

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-3">
            <span className="flex min-w-0 items-center gap-2 text-sm font-medium">
                <PlatformGlyph platform={account.platform} size={14} />
                <span className="truncate" translate="no">
                    {account.name}
                </span>
                <span className="text-xs font-normal text-muted-foreground">
                    {account.disabled
                        ? 'Paused account'
                        : platformLabel(account.platform)}
                </span>
            </span>
            <span className="flex flex-wrap gap-x-6 gap-y-2">
                {option(
                    'comment',
                    'Comments',
                    account.comments,
                    account.can_comments,
                    account.platform === 'linkedin'
                        ? 'Comments need the special LinkedIn permission'
                        : 'Comments are not available',
                )}
                {option(
                    'message',
                    'Private messages',
                    account.messages,
                    account.can_messages,
                    account.platform === 'linkedin'
                        ? 'LinkedIn does not allow messages'
                        : 'Reconnect the account to allow messages',
                )}
            </span>
        </li>
    );
}

export default function AutoReplies({
    setting,
    accounts,
    rules,
    summary,
    log,
    countsClicks,
    canManage,
}: Props) {
    const [creating, setCreating] = useState(false);
    const tile = (value: number | null) => ({ value, delta: null });
    const active = rules.filter((rule) => rule.enabled);
    const listening = accounts.some(
        (account) =>
            (account.comments && account.can_comments) ||
            (account.messages && account.can_messages),
    );
    const missing =
        active.length === 0
            ? 'Create at least one reply so there is something to answer.'
            : listening
              ? null
              : 'Choose below which accounts answer by themselves.';

    return (
        <>
            <Head title="Automatic replies" />
            <div className="space-y-6 p-4 md:p-6">
                <Heading
                    title="Automatic replies"
                    description="Answer comments and messages right away and lead people to your website or WhatsApp, where a person helps them."
                />

                <section
                    className={`${SECTION} flex flex-wrap items-center justify-between gap-4 space-y-0`}
                >
                    <div className="min-w-0 flex-1">
                        <p className="font-medium">
                            {setting.enabled
                                ? 'Automatic replies are on'
                                : 'Automatic replies are off'}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {setting.enabled && missing !== null
                                ? missing
                                : 'Only what arrives after you turn them on is answered. You can stop everything here at any time.'}
                        </p>
                    </div>
                    <Switch
                        checked={setting.enabled}
                        disabled={!canManage}
                        onCheckedChange={(enabled) =>
                            router.put(
                                AutoReplyController.power().url,
                                { enabled },
                                { preserveScroll: true },
                            )
                        }
                        aria-label="Automatic replies"
                    />
                </section>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatTile
                        label="Automatic replies sent"
                        metric={tile(summary.sent)}
                        caption={`Last ${summary.days} days`}
                        deltaLabel=""
                    />
                    <StatTile
                        label="Left to a person"
                        metric={tile(summary.held)}
                        caption={`Last ${summary.days} days`}
                        deltaLabel=""
                    />
                    <StatTile
                        label="Clicks to the website"
                        metric={tile(summary.website)}
                        caption="From automatic replies"
                        deltaLabel=""
                    />
                    <StatTile
                        label="Clicks to WhatsApp"
                        metric={tile(summary.whatsapp)}
                        caption="From automatic replies"
                        deltaLabel=""
                    />
                </div>
                {!countsClicks && (
                    <p className="text-xs text-muted-foreground">
                        Clicks will be counted when the platform has a public
                        address. Until then the replies carry the normal links.
                    </p>
                )}

                <section className={SECTION}>
                    <div>
                        <h2 className="text-lg font-semibold">
                            Where people should go
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Your replies use this website and this WhatsApp.
                        </p>
                    </div>
                    <Form
                        {...AutoReplyController.update.form()}
                        options={{ preserveScroll: true }}
                    >
                        {({ errors, processing }) => (
                            <fieldset
                                disabled={!canManage}
                                className="space-y-3"
                            >
                                <div className="grid gap-3 md:grid-cols-2">
                                    <label className="grid content-start gap-1 text-sm">
                                        Website
                                        <input
                                            name="website_url"
                                            inputMode="url"
                                            defaultValue={
                                                setting.website_url ?? ''
                                            }
                                            className={INPUT}
                                        />
                                        {errors.website_url && (
                                            <span className="text-destructive">
                                                {errors.website_url}
                                            </span>
                                        )}
                                    </label>
                                    <label className="grid content-start gap-1 text-sm">
                                        WhatsApp number with country code
                                        <input
                                            name="whatsapp_number"
                                            inputMode="tel"
                                            defaultValue={
                                                setting.whatsapp_number
                                                    ? `+${setting.whatsapp_number}`
                                                    : ''
                                            }
                                            className={INPUT}
                                        />
                                        {errors.whatsapp_number && (
                                            <span className="text-destructive">
                                                {errors.whatsapp_number}
                                            </span>
                                        )}
                                    </label>
                                </div>
                                <label className="grid gap-1 text-sm">
                                    Message already written when they open
                                    WhatsApp
                                    <input
                                        name="whatsapp_message"
                                        maxLength={200}
                                        defaultValue={
                                            setting.whatsapp_message ?? ''
                                        }
                                        className={INPUT}
                                    />
                                </label>
                                <details className="text-sm">
                                    <summary className="cursor-pointer text-muted-foreground">
                                        Delicate words
                                    </summary>
                                    <label className="mt-2 grid gap-1">
                                        <span className="text-xs text-muted-foreground">
                                            Whoever writes one of these gets a
                                            person, not an automatic reply, and
                                            your team is notified. Separate them
                                            with commas.
                                        </span>
                                        <textarea
                                            name="delicate_words"
                                            aria-label="Delicate words"
                                            rows={5}
                                            defaultValue={setting.delicate_words.join(
                                                ', ',
                                            )}
                                            className={INPUT}
                                        />
                                    </label>
                                </details>
                                {canManage && (
                                    <button
                                        type="submit"
                                        disabled={processing}
                                        className={BUTTON}
                                    >
                                        Save
                                    </button>
                                )}
                            </fieldset>
                        )}
                    </Form>
                </section>

                <section className={SECTION}>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-semibold">Replies</h2>
                            <p className="text-sm text-muted-foreground">
                                The first one that fits is used. Each person
                                gets one automatic reply per post, and none if
                                your team already answered.
                            </p>
                        </div>
                        {canManage && rules.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setCreating(!creating)}
                                className="rounded-md border border-border px-3 py-1.5 text-sm hover:bg-muted"
                            >
                                {creating ? 'Cancel' : 'New reply'}
                            </button>
                        )}
                    </div>
                    {creating && (
                        <div className="rounded-lg border border-border p-4">
                            <RuleForm
                                canManage
                                onSaved={() => setCreating(false)}
                            />
                        </div>
                    )}
                    {rules.length === 0 && !creating && (
                        <div className="space-y-3">
                            <p className="text-sm text-muted-foreground">
                                There are no replies yet. Save your website and
                                WhatsApp first, then start with our examples.
                            </p>
                            {canManage && (
                                <div className="flex flex-wrap items-center gap-3">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.post(
                                                AutoReplyController.starter()
                                                    .url,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                        className={BUTTON}
                                    >
                                        Start with examples
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setCreating(true)}
                                        className="text-sm underline underline-offset-2"
                                    >
                                        Write my own
                                    </button>
                                </div>
                            )}
                        </div>
                    )}
                    <div className="divide-y divide-border">
                        {rules.map((rule, position) => (
                            <details key={rule.id} className="py-3">
                                <summary className="cursor-pointer text-sm">
                                    <span
                                        className="font-medium"
                                        translate="no"
                                    >
                                        {rule.name}
                                    </span>{' '}
                                    {!rule.enabled && (
                                        <Badge variant="secondary">Off</Badge>
                                    )}
                                    <span className="mt-0.5 block truncate text-xs text-muted-foreground">
                                        {rule.keywords.length === 0
                                            ? 'When no other reply fits'
                                            : rule.keywords.join(', ')}
                                    </span>
                                </summary>
                                <div className="mt-3 space-y-3">
                                    <RuleForm
                                        rule={rule}
                                        canManage={canManage}
                                    />
                                    {canManage && (
                                        <div className="flex gap-4 text-sm">
                                            {position > 0 && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.put(
                                                            AutoReplyController.moveUp(
                                                                rule.id,
                                                            ).url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                    className="underline underline-offset-2"
                                                >
                                                    Move up
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.delete(
                                                        AutoReplyController.destroy(
                                                            rule.id,
                                                        ).url,
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                className="text-destructive underline underline-offset-2"
                                            >
                                                Delete reply
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </details>
                        ))}
                    </div>
                </section>

                <TryIt />

                <section className={SECTION}>
                    <div>
                        <h2 className="text-lg font-semibold">Accounts</h2>
                        <p className="text-sm text-muted-foreground">
                            On Instagram nobody can tap a link in a comment, so
                            we write the website and the number as plain text.
                        </p>
                    </div>
                    {accounts.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Connect a Facebook, Instagram or LinkedIn account
                            first.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {accounts.map((account) => (
                                <AccountRow
                                    key={account.id}
                                    account={account}
                                    canManage={canManage}
                                />
                            ))}
                        </ul>
                    )}
                </section>

                <section className={SECTION}>
                    <h2 className="text-lg font-semibold">What was answered</h2>
                    {log.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nothing yet. Each automatic reply will appear here.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {log.map((entry) => (
                                <li key={entry.id} className="space-y-1 py-3">
                                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <PlatformGlyph
                                            platform={entry.platform}
                                        />
                                        {entry.person ? (
                                            <span
                                                className="font-medium text-foreground"
                                                translate="no"
                                            >
                                                {entry.person}
                                            </span>
                                        ) : (
                                            <span className="font-medium text-foreground">
                                                Person without a name
                                            </span>
                                        )}
                                        <span>
                                            {entry.channel === 'comment'
                                                ? 'In a comment'
                                                : 'In a private message'}
                                        </span>
                                        <span>{relativeTime(entry.at)}</span>
                                        <Badge
                                            variant={
                                                STATUS[entry.status].variant
                                            }
                                        >
                                            {STATUS[entry.status].label}
                                        </Badge>
                                    </div>
                                    <p
                                        className="break-words whitespace-pre-wrap"
                                        translate="no"
                                    >
                                        {entry.incoming}
                                    </p>
                                    {entry.text && (
                                        <p
                                            className="border-l-2 border-primary/40 pl-3 break-words text-muted-foreground"
                                            translate="no"
                                        >
                                            {entry.text}
                                        </p>
                                    )}
                                    {entry.reason && (
                                        <p className="text-xs text-muted-foreground">
                                            {REASON[entry.reason]}
                                            {entry.detail && (
                                                <span translate="no">
                                                    {' '}
                                                    {entry.detail}
                                                </span>
                                            )}
                                        </p>
                                    )}
                                    {(entry.status === 'held' ||
                                        entry.status === 'failed') && (
                                        <Link
                                            href={
                                                entry.channel === 'comment'
                                                    ? engagementRoute()
                                                    : messagesRoute()
                                            }
                                            className="text-xs font-medium underline underline-offset-2"
                                        >
                                            Answer in the inbox
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

AutoReplies.layout = {
    breadcrumbs: [{ title: 'Automatic replies', href: autoRepliesRoute().url }],
};
