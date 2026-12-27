<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class AssertInboxChannelConnected
{
    /**
     * @throws ValidationException
     */
    public static function execute(SocialAccount $account, User $user, string $field = 'text'): void
    {
        if ($account->status === Status::Connected) {
            return;
        }

        throw ValidationException::withMessages([$field => self::refusal($account, $user)]);
    }

    private static function refusal(SocialAccount $account, User $user): string
    {
        $network = $account->platform->label();

        if ($user->can('manageAccounts', $account->workspace)) {
            return __('inbox.errors.channel_disconnected', ['network' => $network]);
        }

        return __('inbox.errors.channel_disconnected_member', ['network' => $network]);
    }
}
