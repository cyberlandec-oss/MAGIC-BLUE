<?php

declare(strict_types=1);

namespace App\Http\Requests\AutoReplies;

use App\Models\AutoReplyRule;
use App\Services\AutoReplies\ReplyWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Override;

class UpdateAutoReplySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AutoReplyRule::class) ?? false;
    }

    #[Override]
    protected function prepareForValidation(): void
    {
        $website = trim($this->string('website_url')->toString());

        $this->merge([
            'website_url' => $website === '' || str_contains($website, '://') ? $website : 'https://'.$website,
            // People write it with spaces, dashes and a plus sign, or with 00.
            'whatsapp_number' => (string) preg_replace('/^00|\D+/', '', trim($this->string('whatsapp_number')->toString())),
            'delicate_words' => StoreAutoReplyRuleRequest::words($this->string('delicate_words')->toString()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'website_url' => ['nullable', 'url:http,https', 'max:500'],
            'whatsapp_number' => ['nullable', 'regex:/^[1-9]\d{8,14}$/'],
            'whatsapp_message' => ['nullable', 'string', 'max:200'],
            'delicate_words' => ['array', 'max:150'],
            'delicate_words.*' => ['string', 'max:60'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $texts = AutoReplyRule::query()->where('workspace_id', $this->user()?->current_workspace_id)
                ->get()->flatMap(fn (AutoReplyRule $rule): array => $rule->texts)->implode("\n");

            foreach (['website_url' => ReplyWriter::WEBSITE, 'whatsapp_number' => ReplyWriter::WHATSAPP] as $field => $placeholder) {
                if (blank($this->input($field)) && str_contains($texts, $placeholder)) {
                    $validator->errors()->add($field, __('Some replies use it. Change those replies first.'));
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function messages(): array
    {
        return ['whatsapp_number.regex' => __('Write the number with its country code, for example +593 99 123 4567.')];
    }
}
