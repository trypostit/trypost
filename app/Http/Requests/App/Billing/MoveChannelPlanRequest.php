<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Billing;

use Illuminate\Foundation\Http\FormRequest;

class MoveChannelPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeChannelBilling', $this->user()->account);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
