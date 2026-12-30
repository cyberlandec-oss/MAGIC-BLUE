<?php

declare(strict_types=1);

namespace App\Http\Requests\Commercial;

use App\Models\SalesCampaign;
use App\Support\SalesRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSalesCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        $campaign = SalesCampaign::query()
            ->where('workspace_id', $this->user()?->current_workspace_id)
            ->find($this->route('campaign'));

        return $campaign !== null
            && ($this->user()?->can('update', $campaign) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return SalesRules::campaign('required');
    }
}
