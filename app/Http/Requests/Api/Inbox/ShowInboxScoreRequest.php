<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inbox;

use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxDateRange;
use App\Services\Inbox\InboxDrivers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowInboxScoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'channels' => ['sometimes', 'nullable', 'array'],
            'range' => ['sometimes', 'nullable', Rule::enum(InboxDateRange::class)],
            'channels.*' => ['bail', 'uuid', Rule::exists('social_accounts', 'id')->where('workspace_id', $this->user()->current_workspace_id)->whereIn('platform', app(InboxDrivers::class)->networkValues())],
        ];
    }

    public function channels(): ChannelSelection
    {
        return ChannelSelection::requested((array) $this->validated('channels'));
    }

    public function range(): InboxDateRange
    {
        return $this->enum('range', InboxDateRange::class) ?? InboxDateRange::DEFAULT;
    }
}
