<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Subscription;

use App\Enums\Admin\Billing\SubscriptionStatusFilter;
use App\Enums\Analytics\DateRangePreset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexSubscriptionRequest extends FormRequest
{
    public const int MAX_DAYS_BACK = 730;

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
            'status' => ['nullable', Rule::enum(SubscriptionStatusFilter::class)],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function status(): SubscriptionStatusFilter
    {
        return $this->enum('status', SubscriptionStatusFilter::class) ?? SubscriptionStatusFilter::All;
    }

    public function search(): ?string
    {
        return $this->validated('search');
    }
}
