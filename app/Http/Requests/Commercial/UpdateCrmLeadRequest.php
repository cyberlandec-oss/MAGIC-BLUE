<?php

declare(strict_types=1);

namespace App\Http\Requests\Commercial;

use App\Models\CrmLead;
use App\Support\SalesRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCrmLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lead = CrmLead::query()
            ->where('workspace_id', $this->user()?->current_workspace_id)
            ->find($this->route('lead'));

        return $lead !== null && ($this->user()?->can('update', $lead) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return SalesRules::lead('required', $this->user()?->current_workspace_id);
    }
}
