<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Post;

use App\Enums\Analytics\DateRangePreset;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Http\Requests\Admin\Concerns\PicksNetworks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPostRequest extends FormRequest
{
    use PicksNetworks;

    public const int MAX_DAYS_BACK = 365;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $today = now($this->user()->timezone);
        $earliestDay = $today->subDays(self::MAX_DAYS_BACK)->toDateString();
        $custom = $this->input('range') === DateRangePreset::Custom->value;

        return [
            'range' => ['nullable', Rule::enum(DateRangePreset::class)->only([...DateRangePreset::admin(), DateRangePreset::Custom])],
            'start' => [Rule::requiredIf($custom), 'nullable', 'date_format:Y-m-d', "after_or_equal:{$earliestDay}"],
            'end' => [Rule::requiredIf($custom), 'nullable', 'date_format:Y-m-d', 'after_or_equal:start', "before_or_equal:{$today->toDateString()}"],
            'networks' => ['nullable', 'array'],
            'networks.*' => ['string', Rule::in(Platform::enabledNetworks())],
            'categories' => ['nullable', 'array'],
            'categories.*' => [Rule::enum(ErrorCategory::class)],
        ];
    }

    /**
     * @return list<ErrorCategory>
     */
    public function categories(): array
    {
        return $this->enums('categories', ErrorCategory::class);
    }
}
