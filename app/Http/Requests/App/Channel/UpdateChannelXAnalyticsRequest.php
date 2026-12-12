<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Channel;

use App\Http\Controllers\App\Concerns\EnsuresChannelInCurrentWorkspace;
use App\Models\SocialAccount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpFoundation\Response;

class UpdateChannelXAnalyticsRequest extends FormRequest
{
    use EnsuresChannelInCurrentWorkspace;

    public function authorize(): bool
    {
        /** @var SocialAccount $account */
        $account = $this->route('account');
        $user = $this->user();

        $this->ensureCurrentWorkspace($this, $account);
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
