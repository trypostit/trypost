<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\MessageLimit;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Wallet\Operation;
use App\Exceptions\Inbox\ReplyWindowClosedException;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Inbox\DirectMessageReplyWindow;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SendInboxDirectMessage
{
    private const int DEFAULT_WINDOW_HOURS = 24;

    public static function execute(InboxConversation $conversation, User $user, string $text): InboxMessage
    {
        $text = Str::trim($text);
        $account = $conversation->socialAccount;
        $driver = DirectMessageReplyWindow::of($conversation)->driver();

        if (! $driver) {
            throw ValidationException::withMessages(['conversation' => __('inbox.errors.not_direct_message')]);
        }

        AssertInboxChannelConnected::execute($account, $user, 'text');

        self::assertWindowOpen($conversation);

        if (blank($text)) {
            throw ValidationException::withMessages(['text' => __('inbox.errors.empty_message')]);
        }

        $limit = $driver->directMessageLimit($account);

        if (! $limit->fits($driver->directMessageText($conversation, $text))) {
            throw ValidationException::withMessages(['text' => self::tooLongMessage($limit, $account)]);
        }

        AssertXInboxWrite::execute($account, Operation::XDirectMessageCreate, 'text');

        return QueueOutboundInboxMessage::directMessage($conversation, $user, $text);
    }

    /**
     * Refuses a message once the network's time to answer the person's last
     * message has run out (Instagram and Messenger: 24 hours), or before the
     * person ever wrote, read live.
     *
     * @throws ReplyWindowClosedException
     */
    public static function assertWindowOpen(InboxConversation $conversation): void
    {
        if (DirectMessageReplyWindow::of($conversation)->isOpen()) {
            return;
        }

        throw ReplyWindowClosedException::withMessages(['text' => __('inbox.errors.window_closed', [
            'network' => $conversation->socialAccount->platform->label(),
            'person' => self::person($conversation),
            'window' => trans_choice('inbox.errors.window_hours', self::windowHours($conversation)),
        ])]);
    }

    private static function tooLongMessage(MessageLimit $limit, SocialAccount $account): string
    {
        if ($limit->unit === ReplyLengthUnit::Bytes) {
            return __('inbox.errors.message_too_long_for_network', ['network' => $account->platform->label()]);
        }

        return __('inbox.errors.message_too_long', ['max' => $limit->max]);
    }

    private static function windowHours(InboxConversation $conversation): int
    {
        $endsAt = DirectMessageReplyWindow::of($conversation)->endsAt();

        if (blank($endsAt) || blank($conversation->last_inbound_at)) {
            return self::DEFAULT_WINDOW_HOURS;
        }

        return (int) round($conversation->last_inbound_at->diffInHours($endsAt));
    }

    private static function person(InboxConversation $conversation): ?string
    {
        if (filled($conversation->participant_username)) {
            return "@{$conversation->participant_username}";
        }

        return $conversation->participant_name;
    }
}
