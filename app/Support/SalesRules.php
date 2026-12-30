<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\LeadStatus;
use App\Enums\SalesCampaignStatus;
use Illuminate\Validation\Rule;

/**
 * Validation of campaigns and leads, shared by the web forms and the AI assistant
 * connection. `$status` is `required` or `nullable`.
 */
final class SalesRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function campaign(string $status): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'utm_source' => ['nullable', 'string', 'max:255'],
            'utm_medium' => ['nullable', 'string', 'max:255'],
            'utm_campaign' => ['nullable', 'string', 'max:255'],
            'utm_term' => ['nullable', 'string', 'max:255'],
            'utm_content' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => [$status, Rule::enum(SalesCampaignStatus::class)],
            'track_clicks' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function lead(string $status, ?string $workspaceId): array
    {
        return [
            'name' => ['nullable', 'string', 'max:120', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:name'],
            'sales_campaign_id' => [
                'nullable',
                'uuid',
                Rule::exists('sales_campaigns', 'id')->where('workspace_id', $workspaceId),
            ],
            'status' => [$status, Rule::enum(LeadStatus::class)],
        ];
    }
}
