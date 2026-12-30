import { Form } from '@inertiajs/react';
import { useState } from 'react';

import AutoReplyController from '@/actions/App/Http/Controllers/AutoReplyController';

import { BUTTON, INPUT } from './types';
import type { Rule } from './types';

const MAX_TEXTS = 5;

/** Creates a reply, or edits the given one. */
export function RuleForm({
    rule,
    canManage,
    onSaved,
}: {
    rule?: Rule;
    canManage: boolean;
    onSaved?: () => void;
}) {
    const [count, setCount] = useState(Math.max(1, rule?.texts.length ?? 1));

    return (
        <Form
            {...(rule
                ? AutoReplyController.updateRule.form(rule.id)
                : AutoReplyController.store.form())}
            options={{ preserveScroll: true }}
            onSuccess={onSaved}
        >
            {({ errors, processing }) => (
                <fieldset disabled={!canManage} className="space-y-3">
                    <div className="grid gap-3 md:grid-cols-2">
                        <label className="grid gap-1 text-sm">
                            Name
                            <input
                                name="name"
                                required
                                maxLength={80}
                                defaultValue={rule?.name}
                                className={INPUT}
                            />
                            {errors.name && (
                                <span className="text-destructive">
                                    {errors.name}
                                </span>
                            )}
                        </label>
                        <label className="grid gap-1 text-sm">
                            Where to use it
                            <select
                                name="channel"
                                defaultValue={rule?.channel ?? ''}
                                className={INPUT}
                            >
                                <option value="">Comments and messages</option>
                                <option value="comment">Only comments</option>
                                <option value="message">
                                    Only private messages
                                </option>
                            </select>
                        </label>
                    </div>
                    <label className="grid gap-1 text-sm">
                        When they write any of these words
                        <input
                            name="keywords"
                            defaultValue={rule?.keywords.join(', ')}
                            className={INPUT}
                        />
                        <span className="text-xs text-muted-foreground">
                            Separate them with commas. Leave it empty to make
                            this the general reply, used when no other fits.
                        </span>
                    </label>
                    <div className="space-y-2">
                        <p className="text-sm">Answer with</p>
                        {Array.from({ length: count }, (_, index) => (
                            <textarea
                                key={index}
                                name="texts[]"
                                aria-label={`Version ${index + 1}`}
                                required={index === 0}
                                maxLength={250}
                                rows={2}
                                defaultValue={rule?.texts[index]}
                                className={INPUT}
                            />
                        ))}
                        <p className="text-xs text-muted-foreground">
                            Write {'{name}'}, {'{website}'} or {'{whatsapp}'}{' '}
                            and we fill them in. With several versions we take
                            turns, so replies do not all look the same.
                        </p>
                        {Object.entries(errors)
                            .filter(
                                ([key]) =>
                                    key.startsWith('texts') ||
                                    key.startsWith('keywords'),
                            )
                            .map(([key, message]) => (
                                <p
                                    key={key}
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {message}
                                </p>
                            ))}
                        {canManage && count < MAX_TEXTS && (
                            <button
                                type="button"
                                onClick={() => setCount(count + 1)}
                                className="text-sm underline underline-offset-2"
                            >
                                Add another version
                            </button>
                        )}
                    </div>
                    <div>
                        <input type="hidden" name="enabled" value="0" />
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="enabled"
                                value="1"
                                defaultChecked={rule?.enabled ?? true}
                            />
                            Use this reply
                        </label>
                    </div>
                    {canManage && (
                        <button
                            type="submit"
                            disabled={processing}
                            className={BUTTON}
                        >
                            {rule ? 'Save changes' : 'Create reply'}
                        </button>
                    )}
                </fieldset>
            )}
        </Form>
    );
}
