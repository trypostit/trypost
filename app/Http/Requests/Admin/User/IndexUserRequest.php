<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\User;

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
        ];
    }

    public function status(): UserStatusFilter
    {
        return $this->enum('status', UserStatusFilter::class) ?? UserStatusFilter::All;
    }
}
