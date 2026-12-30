import { useHttp } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import AutoReplyController from '@/actions/App/Http/Controllers/AutoReplyController';

import { BUTTON, INPUT, SECTION } from './types';

type Answer = {
    outcome: 'reply' | 'delicate' | 'none';
    word: string | null;
    rule: string | null;
    text: string | null;
};

/** Shows what would be answered, without sending anything. */
export function TryIt() {
    const http = useHttp<
        { text: string; platform: string; channel: string },
        Answer
    >({ text: '', platform: 'facebook', channel: 'comment' });
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [failed, setFailed] = useState(false);

    async function submit(event: FormEvent) {
        event.preventDefault();
        setFailed(false);
        const onFailure = () => setFailed(true);
        try {
            setAnswer(
                (await http.post(AutoReplyController.preview().url, {
                    onError: onFailure,
                    onHttpException: onFailure,
                    onNetworkError: onFailure,
                })) ?? null,
            );
        } catch {
            // Reported through the callbacks above.
        }
    }

    return (
        <section className={SECTION}>
            <div>
                <h2 className="text-lg font-semibold">Try it</h2>
                <p className="text-sm text-muted-foreground">
                    Write what a customer would write and see the answer.
                    Nothing is sent.
                </p>
            </div>
            <form
                onSubmit={(event) => void submit(event)}
                className="space-y-3"
            >
                <div className="grid gap-3 md:grid-cols-[1fr_auto_auto]">
                    <input
                        aria-label="What the customer writes"
                        required
                        maxLength={1000}
                        value={http.data.text}
                        onChange={(event) =>
                            http.setData('text', event.target.value)
                        }
                        className={INPUT}
                    />
                    <select
                        aria-label="Network"
                        value={http.data.platform}
                        onChange={(event) =>
                            http.setData('platform', event.target.value)
                        }
                        className={INPUT}
                    >
                        <option value="facebook">Facebook</option>
                        <option value="instagram">Instagram</option>
                        <option value="linkedin">LinkedIn</option>
                    </select>
                    <select
                        aria-label="Where they write"
                        value={http.data.channel}
                        onChange={(event) =>
                            http.setData('channel', event.target.value)
                        }
                        className={INPUT}
                    >
                        <option value="comment">In a comment</option>
                        <option value="message">In a private message</option>
                    </select>
                </div>
                <button
                    type="submit"
                    disabled={http.processing}
                    className={BUTTON}
                >
                    See the answer
                </button>
            </form>
            <div aria-live="polite">
                {failed && (
                    <p className="text-sm text-destructive">
                        Something went wrong. Try again.
                    </p>
                )}
                {!failed && answer?.outcome === 'reply' && (
                    <div className="space-y-1 rounded-lg bg-muted/50 p-3 text-sm">
                        <p className="break-words" translate="no">
                            {answer.text}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {`Reply used: ${answer.rule}`}
                        </p>
                    </div>
                )}
                {!failed && answer?.outcome === 'delicate' && (
                    <p className="rounded-lg bg-muted/50 p-3 text-sm">
                        {`It is not answered automatically because it says “${answer.word}”. Your team gets a notification.`}
                    </p>
                )}
                {!failed && answer?.outcome === 'none' && (
                    <p className="rounded-lg bg-muted/50 p-3 text-sm">
                        No reply fits, so it stays in your inbox. A general
                        reply would cover it.
                    </p>
                )}
            </div>
        </section>
    );
}
