import { Head, router } from '@inertiajs/react';

import AiAssistantsController from '@/actions/App/Http/Controllers/Settings/AiAssistantsController';
import { useConfirm } from '@/components/common/confirm-dialog';
import Heading from '@/components/common/heading';
import { Button } from '@/components/ui/button';
import { Check, Copy } from '@/components/ui/icons';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { dayjs } from '@/lib/datetime/dayjs';
import { index as aiAssistantsRoute } from '@/routes/ai-assistants';

type AccessLevel = { value: string; label: string; description: string };

type Assistant = {
    id: string;
    name: string;
    workspace: string;
    access: string;
    connected_at: string | null;
};

type Props = {
    endpoint: string;
    accessLevels: AccessLevel[];
    assistants: Assistant[];
};

function CopyField({ label, value }: { label: string; value: string }) {
    const [copiedText, copy] = useClipboard();

    return (
        <div className="flex gap-2">
            <Input
                readOnly
                aria-label={label}
                value={value}
                className="font-mono text-sm"
                onFocus={(event) => event.target.select()}
            />
            <Button
                type="button"
                variant="outline"
                size="icon"
                aria-label={`Copy ${label}`}
                onClick={() => void copy(value)}
            >
                {copiedText === value ? <Check /> : <Copy />}
            </Button>
        </div>
    );
}

export default function AiAssistants({
    endpoint,
    accessLevels,
    assistants,
}: Props) {
    const confirm = useConfirm();
    const isLocal = ['localhost', '127.0.0.1'].includes(
        new URL(endpoint).hostname,
    );

    async function disconnect(assistant: Assistant) {
        const confirmed = await confirm({
            title: `Disconnect ${assistant.name}?`,
            description:
                'It loses access right away. You can connect it again later.',
            actionLabel: 'Disconnect',
            destructive: true,
        });

        if (confirmed) {
            router.delete(AiAssistantsController.destroy(assistant.id).url, {
                preserveScroll: true,
            });
        }
    }

    return (
        <>
            <Head title="AI assistants" />

            <h1 className="sr-only">AI assistants</h1>

            <section className="space-y-4">
                <Heading
                    variant="small"
                    title="Connect an assistant"
                    description="Ask Claude or ChatGPT about your posts and results, or have it prepare drafts for you"
                />

                <p className="text-sm">
                    In your assistant, add a custom connector (also called an
                    MCP server) with this address. Then sign in here and choose
                    what it may do.
                </p>
                <CopyField label="connection address" value={endpoint} />

                <p className="text-sm">In Claude Code, run this command:</p>
                <CopyField
                    label="Claude Code command"
                    value={`claude mcp add --transport http redes ${endpoint}`}
                />

                {isLocal && (
                    <p className="rounded-lg border border-border bg-muted/50 p-3 text-sm text-muted-foreground">
                        This installation runs on this computer, so only
                        programs installed on it can connect. Claude and ChatGPT
                        on the web need a public address.
                    </p>
                )}
            </section>

            <section className="space-y-4">
                <Heading
                    variant="small"
                    title="Connected assistants"
                    description="Change what each one may do, or disconnect it"
                />

                {assistants.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No assistant is connected yet.
                    </p>
                ) : (
                    <ul className="divide-y divide-border rounded-lg border border-border">
                        {assistants.map((assistant) => (
                            <li key={assistant.id} className="space-y-3 p-4">
                                <div className="flex items-start justify-between gap-4">
                                    <div className="min-w-0">
                                        <p className="font-medium break-words">
                                            {assistant.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {assistant.workspace}
                                            {assistant.connected_at &&
                                                ` · ${dayjs(assistant.connected_at).format('MMM D, YYYY')}`}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            void disconnect(assistant)
                                        }
                                    >
                                        Disconnect
                                    </Button>
                                </div>
                                <select
                                    aria-label={`Access for ${assistant.name}`}
                                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                    value={assistant.access}
                                    onChange={(event) =>
                                        router.patch(
                                            AiAssistantsController.update(
                                                assistant.id,
                                            ).url,
                                            { access: event.target.value },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {accessLevels.map((level) => (
                                        <option
                                            key={level.value}
                                            value={level.value}
                                        >
                                            {level.label}
                                        </option>
                                    ))}
                                </select>
                                <p className="text-sm text-muted-foreground">
                                    {
                                        accessLevels.find(
                                            (level) =>
                                                level.value ===
                                                assistant.access,
                                        )?.description
                                    }
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </>
    );
}

AiAssistants.layout = {
    breadcrumbs: [{ title: 'AI assistants', href: aiAssistantsRoute() }],
};
