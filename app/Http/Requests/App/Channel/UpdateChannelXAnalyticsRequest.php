<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Channel;

use App\Models\SocialAccount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpFoundation\Response;

class UpdateChannelXAnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SocialAccount $account */
        $account = $this->route('account');
        $user = $this->user();

        abort_unless($account->workspace_id === $user->current_workspace_id, Response::HTTP_NOT_FOUND);
        abort_unless($account->billsXReads(), Response::HTTP_NOT_FOUND);

        return $user->can('manageBilling', $user->currentWorkspace->account);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
        ];
    }
}
