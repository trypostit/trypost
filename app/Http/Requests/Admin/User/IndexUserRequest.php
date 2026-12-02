<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\User;

use App\Enums\Admin\UserPlanFilter;
use App\Enums\Admin\UserStatusFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserRequest extends FormRequest
{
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
            'status' => ['nullable', Rule::enum(UserStatusFilter::class)],
            'plan' => ['nullable', Rule::enum(UserPlanFilter::class)],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function status(): UserStatusFilter
    {
        return $this->enum('status', UserStatusFilter::class) ?? UserStatusFilter::All;
    }

    public function plan(): UserPlanFilter
    {
        return $this->enum('plan', UserPlanFilter::class) ?? UserPlanFilter::Any;
    }
}
