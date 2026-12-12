<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Quota;

use App\Enums\Analytics\DateRangePreset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexQuotaRequest extends FormRequest
{
    /** X keeps 90 days of usage. */
    public const int MAX_DAYS_BACK = 90;

    /** X counts and bills its usage by UTC days, so its charts do too. */
    public const string TIMEZONE = 'UTC';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'range' => ['nullable', Rule::enum(DateRangePreset::class)->only(DateRangePreset::admin())],
        ];
    }
}
