<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CrmLead;
use App\Models\SalesCampaign;

final class SalesView
{
    /**
     * @return array<string, mixed>
     */
    public static function campaign(SalesCampaign $campaign): array
    {
        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'utm_source' => $campaign->utm_source,
            'utm_medium' => $campaign->utm_medium,
            'utm_campaign' => $campaign->utm_campaign,
            'utm_term' => $campaign->utm_term,
            'utm_content' => $campaign->utm_content,
            'starts_on' => $campaign->starts_on?->toDateString(),
            'ends_on' => $campaign->ends_on?->toDateString(),
            'status' => $campaign->status->value,
            'track_clicks' => $campaign->track_clicks,
            'leads_count' => $campaign->leads_count,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function lead(CrmLead $lead): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'email' => $lead->email,
            'status' => $lead->status->value,
            'campaign_id' => $lead->sales_campaign_id,
            'campaign_name' => $lead->campaign?->name,
        ];
    }
}
