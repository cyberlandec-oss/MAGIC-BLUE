<?php

declare(strict_types=1);

namespace App\Http\Requests\Commercial;

use App\Models\CrmLead;
use App\Support\SalesRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreCrmLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CrmLead::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return SalesRules::lead('nullable', $this->user()?->current_workspace_id);
    }
}
