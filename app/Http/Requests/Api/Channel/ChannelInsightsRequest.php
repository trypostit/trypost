<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Channel;

use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Dto\Analytics\PublicationFilter;
use App\Enums\Analytics\DateRangePreset;
use App\Enums\Analytics\PublicationPeriod;
use App\Models\SocialAccount;
use App\Support\Analytics\ChannelMetrics;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ChannelInsightsRequest extends FormRequest
{
    public function authorize(): Response
    {
        $workspace = Gate::forUser($this->user())->inspect('view', $this->user()->currentWorkspace);

        return $workspace->denied() ? $workspace : Gate::forUser($this->user())->inspect('view', $this->channel());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $exclude = Rule::excludeIf(ResolveAnalyticsRangePreset::ignoresDates($this->input('range')));

        return [
            'range' => ['sometimes', Rule::enum(DateRangePreset::class)->only(DateRangePreset::app())],
            'start' => [$exclude, 'required_if:range,custom', 'date_format:Y-m-d'],
            'end' => [$exclude, 'required_if:range,custom', 'date_format:Y-m-d', 'after_or_equal:start'],
            'period' => ['sometimes', Rule::enum(PublicationPeriod::class)],
            'sort' => ['sometimes', Rule::in(ChannelMetrics::sortable())],
            'labels' => ['sometimes', 'array'],
            'labels.*' => ['uuid'],
            'untagged' => ['sometimes', 'boolean'],
            'types' => ['sometimes', 'array'],
            'types.*' => [Rule::in(PublicationFilter::typesFor($this->channel()->platform))],
        ];
    }

    private function channel(): SocialAccount
    {
        return $this->route('account');
    }
}
