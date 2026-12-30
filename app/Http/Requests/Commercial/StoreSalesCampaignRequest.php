<?php

declare(strict_types=1);

namespace App\Http\Requests\Commercial;

use App\Models\SalesCampaign;
use App\Support\SalesRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreSalesCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SalesCampaign::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return SalesRules::campaign('nullable');
    }
}
