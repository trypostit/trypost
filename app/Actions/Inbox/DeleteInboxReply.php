<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\SocialAccount\Status;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\TokenExpiredException;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Contracts\DeletesOwnReplies;
use App\Services\Inbox\InboxDrivers;
use App\Support\ChannelPermissions;
use App\Support\Inbox\InboxSendLimit;
use Illuminate\Validation\ValidationException;

class DeleteInboxReply
{
    public static function allows(InboxMessage $message, ?SocialAccount $account): bool
    {
        if ($message->direction !== MessageDirection::Outbound || filled($message->removed_at) || blank($message->platform_message_id)) {
            return false;
        }

        if (filled($message->delivery_status) && $message->delivery_status !== DeliveryStatus::Sent) {
            return false;
        }

        if ($account?->status !== Status::Connected || ! self::driverFor($account)) {
            return false;
        }

        return ChannelPermissions::grants($account, ChannelPermissions::inboxRemovalScopes($account->platform));
    }

    /**
     * Deletes the reply on the network and, once the network confirms it,
     * removes it from the inbox: a removal the network confirmed, never one
     * inferred.
     */
    public static function execute(InboxMessage $message): void
    {
        $account = $message->socialAccount;

        if (! self::allows($message, $account)) {
            throw ValidationException::withMessages(['message' => __('inbox.errors.not_deletable')]);
        }

        InboxSendLimit::hit($account, 'message');

        try {
            self::driverFor($account)->deleteReply($account, (string) $message->platform_message_id);
        } catch (TokenExpiredException $exception) {
            $account->markAsTokenExpired($exception->getMessage());

            throw self::failure($account);
        } catch (PlatformUnavailableException|SocialPublishException) {
            throw self::failure($account);
        }

        RemoveInboxMessages::execute($account, [(string) $message->platform_message_id]);
    }

    private static function driverFor(SocialAccount $account): ?DeletesOwnReplies
    {
        $driver = app(InboxDrivers::class)->forPlatform($account->platform);

        if (! $driver instanceof DeletesOwnReplies) {
            return null;
        }

        return $driver;
    }

    private static function failure(SocialAccount $account): ValidationException
    {
        return ValidationException::withMessages(['message' => __('inbox.errors.delete_failed', ['network' => $account->platform->label()])]);
    }
}
