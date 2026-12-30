import { Form } from '@inertiajs/react';

import SalesController from '@/actions/App/Http/Controllers/SalesController';

export type Campaign = {
    id: string;
    name: string;
    utm_source: string | null;
    utm_medium: string | null;
    utm_campaign: string | null;
    utm_term: string | null;
    utm_content: string | null;
    starts_on: string | null;
    ends_on: string | null;
    status: string;
    track_clicks: boolean;
    leads_count: number;
    posts_count?: number;
    clicks?: number | null;
};

const INPUT = 'rounded-md border border-input bg-background px-3 py-2';

const UTM_FIELDS = [
    'utm_source',
    'utm_medium',
    'utm_campaign',
    'utm_term',
    'utm_content',
] as const;

/** Creates a campaign, or edits the given one. */
export function CampaignForm({
    campaign,
    canManage,
    countsClicks,
}: {
    campaign?: Campaign;
    canManage: boolean;
    countsClicks: boolean;
}) {
    return (
        <Form
            {...(campaign
                ? SalesController.updateCampaign.form(campaign.id)
                : SalesController.storeCampaign.form())}
            options={{ preserveScroll: true }}
            resetOnSuccess={campaign === undefined}
        >
            {({ errors, processing }) => (
                <fieldset disabled={!canManage} className="space-y-3">
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        <label className="grid gap-1 text-sm">
                            Campaign name
                            <input
                                name="name"
                                required
                                maxLength={120}
                                defaultValue={campaign?.name}
                                className={INPUT}
                            />
                            {errors.name && (
                                <span className="text-destructive">
                                    {errors.name}
                                </span>
                            )}
                        </label>
                        <label className="grid gap-1 text-sm">
                            Starts on
                            <input
                                name="starts_on"
                                type="date"
                                defaultValue={campaign?.starts_on ?? ''}
                                className={INPUT}
                            />
                        </label>
                        <label className="grid gap-1 text-sm">
                            Ends on
                            <input
                                name="ends_on"
                                type="date"
                                defaultValue={campaign?.ends_on ?? ''}
                                className={INPUT}
                            />
                            {errors.ends_on && (
                                <span className="text-destructive">
                                    {errors.ends_on}
                                </span>
                            )}
                        </label>
                        {campaign && (
                            <label className="grid gap-1 text-sm">
                                Status
                                <select
                                    name="status"
                                    defaultValue={campaign.status}
                                    className={INPUT}
                                >
                                    <option value="draft">Draft</option>
                                    <option value="ready">Ready</option>
                                    <option value="archived">Archived</option>
                                </select>
                            </label>
                        )}
                    </div>

                    <div>
                        <input type="hidden" name="track_clicks" value="0" />
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="track_clicks"
                                value="1"
                                defaultChecked={campaign?.track_clicks ?? true}
                            />
                            Count clicks with short links
                        </label>
                        {!countsClicks && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                This will start working when the platform has a
                                public address. Until then the original links
                                are published, marked with the campaign.
                            </p>
                        )}
                    </div>

                    <details className="text-sm">
                        <summary className="cursor-pointer text-muted-foreground">
                            Link tags (UTM)
                        </summary>
                        <p className="my-2 text-xs text-muted-foreground">
                            They tell Google Analytics where each visit came
                            from. Leave them empty to use the network, “social”
                            and the campaign name.
                        </p>
                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {UTM_FIELDS.map((field) => (
                                <label key={field} className="grid gap-1">
                                    {field}
                                    <input
                                        name={field}
                                        maxLength={255}
                                        defaultValue={campaign?.[field] ?? ''}
                                        className={INPUT}
                                    />
                                </label>
                            ))}
                        </div>
                    </details>

                    {canManage && (
                        <button
                            type="submit"
                            disabled={processing}
                            className="w-fit rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                        >
                            {campaign ? 'Save changes' : 'Create campaign'}
                        </button>
                    )}
                </fieldset>
            )}
        </Form>
    );
}
