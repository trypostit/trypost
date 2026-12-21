<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Billing;

use App\Support\Admin\Impersonation;
use Illuminate\Foundation\Http\FormRequest;

class MoveChannelPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (Impersonation::isActive()) {
            return false;
        }

        return (bool) $this->user()?->isAccountOwner();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
