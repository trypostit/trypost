<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Billing;

use App\Support\Admin\Impersonation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RemoveReviewedChannelsRequest extends FormRequest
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
        return [
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [
                'required',
                'string',
                Rule::exists('social_accounts', 'id')->whereIn(
                    'workspace_id',
                    $this->user()->account->workspaces()->pluck('id')->all(),
                ),
            ],
        ];
    }
}
