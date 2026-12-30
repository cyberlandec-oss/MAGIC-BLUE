<?php

declare(strict_types=1);

namespace App\Http\Requests\AutoReplies;

use App\Enums\AutoReplyChannel;
use App\Models\AutoReplyRule;
use App\Models\AutoReplySetting;
use App\Services\AutoReplies\ReplyWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Override;

/**
 * Creates or changes a rule. Words arrive as one text separated by commas.
 */
class StoreAutoReplyRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AutoReplyRule::class) ?? false;
    }

    #[Override]
    protected function prepareForValidation(): void
    {
        $this->merge([
            'channel' => $this->input('channel') ?: null,
            'keywords' => self::words($this->string('keywords')->toString()),
            'texts' => array_values(array_filter(array_map(
                fn (mixed $text): string => is_string($text) ? trim($text) : '',
                (array) $this->input('texts', []),
            ))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'channel' => ['nullable', Rule::enum(AutoReplyChannel::class)],
            'keywords' => ['array', 'max:40'],
            'keywords.*' => ['string', 'max:60'],
            'texts' => ['required', 'array', 'max:5'],
            // Instagram takes comments of up to 300 characters.
            'texts.*' => ['string', 'max:250'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $setting = AutoReplySetting::forWorkspace((string) $this->user()?->current_workspace_id);
            $texts = implode("\n", (array) $this->input('texts'));

            if (str_contains($texts, ReplyWriter::WEBSITE) && blank($setting->website_url)) {
                $validator->errors()->add('texts', __('Add your website above before using {website}.'));
            }

            if (str_contains($texts, ReplyWriter::WHATSAPP) && blank($setting->whatsapp_number)) {
                $validator->errors()->add('texts', __('Add your WhatsApp number above before using {whatsapp}.'));
            }

            $typo = array_diff(
                preg_match_all('/\{[^}]*\}/', $texts, $found) > 0 ? $found[0] : [],
                ['{name}', ReplyWriter::WEBSITE, ReplyWriter::WHATSAPP],
            );

            if ($typo !== []) {
                $validator->errors()->add('texts', __(':text is not known. Use {name}, {website} or {whatsapp}.', ['text' => reset($typo)]));
            }
        }];
    }

    /**
     * @return list<string>
     */
    public static function words(string $text): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), preg_split('/[,;\n]+/', $text) ?: []))));
    }
}
