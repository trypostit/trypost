<?php

declare(strict_types=1);

namespace App\Jobs\Inbox;

use App\Actions\Inbox\MarkInboxThreadAnswered;
use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\SendInboxDirectMessage;
use App\Actions\Media\DeleteOwnedMedia;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Post\Origin;
use App\Events\InboxUpdated;
use App\Exceptions\Inbox\DeliveryUnconfirmedException;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Exceptions\Inbox\InboxDisabledException;
use App\Exceptions\Inbox\ReplyNotAllowedException;
use App\Exceptions\Inbox\ReplyWindowClosedException;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\TokenExpiredException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\PaysPerRequest;
use App\Services\Inbox\Contracts\SendsWithSocialTimeout;
use App\Services\Inbox\InboxDrivers;
use App\Support\Inbox\DeliveryAttempt;
use App\Support\Inbox\RedactedError;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendOutboundInboxMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public string $messageId)
    {
        $this->onQueue('inbox-outbound');
    }

    public function handle(): void
    {
        $message = InboxMessage::query()->with(['socialAccount.workspace.account', 'parent', 'conversation'])->find($this->messageId);

        if (! $message || $message->delivery_status !== DeliveryStatus::Sending) {
            return;
        }

        $account = $message->socialAccount;
        $driver = app(InboxDrivers::class)->forAccount($account);

        if ($driver instanceof SendsWithSocialTimeout) {
            $driver = $driver->forSending();
        }

        $attempt = app(DeliveryAttempt::class);

        try {
            if (! $driver) {
                throw new PlatformUnavailableException('No inbox driver available for this reply.');
            }

            if (! $account->workspace->account->canUseInbox()) {
                throw new PlatformUnavailableException('The inbox is not available for this account.');
            }

            $sent = $this->sendWatchingDelivery($driver, $message, $attempt);
        } catch (Throwable $exception) {
            $this->markSendFailed($message, $exception, $attempt);

            return;
        }

        if (blank($sent->platformMessageId)) {
            $this->markFailed($message, null, DeliveryError::Unconfirmed);

            return;
        }

        try {
            $outbound = $this->storeSentMessage($message, $sent);
        } catch (Throwable $exception) {
            $this->markFailed($message, $exception, $this->deliveryErrorAfterFailure($message));

            return;
        }

        MarkInboxThreadAnswered::execute($outbound);

        $conversation = InboxConversation::query()->find($outbound->inbox_conversation_id);

        if ($conversation) {
            RecountInboxConversation::execute($conversation);
            InboxUpdated::dispatch($conversation->workspace_id, $conversation->id);
        }
    }

    /**
     * X reports its own writes (PaysPerRequest); every other network's
     * writes are followed over HTTP by DeliveryAttempt.
     */
    private function sendWatchingDelivery(InboxDriver $driver, InboxMessage $message, DeliveryAttempt $attempt): SentMessage
    {
        $markAttempted = fn () => $message->forceFill(['delivery_attempted_at' => now()])->save();

        if ($driver instanceof PaysPerRequest) {
            return $this->sendByConversationKind($driver->beforeSending($markAttempted), $message);
        }

        $attempt->watch($markAttempted, $message->id);

        try {
            return $this->sendByConversationKind($driver, $message);
        } finally {
            $attempt->stop();
        }
    }

    private function sendByConversationKind(InboxDriver $driver, InboxMessage $message): SentMessage
    {
        if ($message->conversation?->isDirectMessage()) {
            return $this->sendDirectMessage($driver, $message);
        }

        return $this->sendReply($driver, $message);
    }

    /**
     * A send that may have gone out is never offered again, so a failure
     * after it (storing it, or the worker dying) leaves it unconfirmed.
     */
    private function deliveryErrorAfterFailure(InboxMessage $message): DeliveryError
    {
        if (filled($message->delivery_attempted_at)) {
            return DeliveryError::Unconfirmed;
        }

        return DeliveryError::Failed;
    }

    /**
     * A refusal, a request that never left or a network saying nothing was
     * published can be sent again; a failure once a write may have reached
     * the network leaves the send unconfirmed.
     */
    private function markSendFailed(InboxMessage $message, Throwable $exception, DeliveryAttempt $attempt): void
    {
        $knownError = self::knownDeliveryError($exception);

        if (filled($knownError)) {
            $this->markFailed($message, null, $knownError);

            return;
        }

        if ($exception instanceof SocialPublishException && $exception->publishedNothing()) {
            $this->markFailed($message, $exception);

            return;
        }

        if ($attempt->mayHaveDelivered()) {
            $this->markFailed($message, $exception, DeliveryError::Unconfirmed);

            return;
        }

        $this->markFailed($message, $exception);
    }

    private static function knownDeliveryError(Throwable $exception): ?DeliveryError
    {
        if ($exception instanceof ReplyWindowClosedException) {
            return DeliveryError::WindowClosed;
        }

        if ($exception instanceof DirectMessagesUnavailableException) {
            return DeliveryError::MessagesUnavailable;
        }

        if ($exception instanceof DeliveryUnconfirmedException) {
            return DeliveryError::Unconfirmed;
        }

        if ($exception instanceof ReplyNotAllowedException) {
            return DeliveryError::ReplyNotAllowed;
        }

        if ($exception instanceof InsufficientBalanceException) {
            return DeliveryError::InsufficientBalance;
        }

        if ($exception instanceof InboxDisabledException) {
            return DeliveryError::InboxOff;
        }

        return null;
    }

    private function sendDirectMessage(InboxDriver $driver, InboxMessage $message): SentMessage
    {
        $account = $message->socialAccount;

        if (! $driver instanceof DirectMessageDriver
            || ! $account->platform->isInboxKindEnabled(ConversationKind::DirectMessage)
            || ! $account->hasInboxAccessFor(ConversationKind::DirectMessage)) {
            throw new DirectMessagesUnavailableException;
        }

        SendInboxDirectMessage::assertWindowOpen($message->conversation);

        return $driver->sendDirectMessage($message->socialAccount, $message->conversation, $driver->directMessageText($message->conversation, $message->body));
    }

    private function sendReply(InboxDriver $driver, InboxMessage $message): SentMessage
    {
        if (! $message->parent) {
            throw new PlatformUnavailableException('The message this reply answers is gone.');
        }

        return $driver->reply($message->socialAccount, $message->parent, $message->body);
    }

    private function storeSentMessage(InboxMessage $message, SentMessage $sent): InboxMessage
    {
        $hash = InboxConversation::hashPlatformId($sent->platformMessageId);

        $echo = $this->findEcho($message, $hash);

        if (! $echo) {
            try {
                DB::transaction(fn () => $message->forceFill([
                    'platform_message_id' => $sent->platformMessageId,
                    'platform_message_hash' => $hash,
                    'platform_url' => $sent->platformUrl,
                    'platform_created_at' => $sent->platformCreatedAt,
                    'meta' => $sent->meta,
                    'review_reply_state' => $sent->reviewReplyState,
                    'delivery_status' => DeliveryStatus::Sent,
                    'delivery_error' => null,
                ])->save());

                return $message;
            } catch (UniqueConstraintViolationException $exception) {
                $echo = $this->findEcho($message, $hash) ?? throw $exception;
            }
        }

        return DB::transaction(function () use ($message, $echo, $sent): InboxMessage {
            $echo->forceFill([
                'sent_by_user_id' => $message->sent_by_user_id,
                'origin' => Origin::TryPost,
                'body' => $message->body,
                'review_reply_state' => $sent->reviewReplyState ?? $echo->review_reply_state,
                'delivery_status' => DeliveryStatus::Sent,
                'delivery_error' => null,
                'removed_at' => null,
                ...$this->replacedReviewReplyAttributes($sent),
            ])->save();
            DeleteOwnedMedia::forInboxMessages([$message->id]);
            $message->delete();

            return $echo;
        });
    }

    /**
     * A review keeps one reply on Google, so the stored reply this send
     * replaced takes the new reply's time and drops the old moderation notes.
     *
     * @return array<string, mixed>
     */
    private function replacedReviewReplyAttributes(SentMessage $sent): array
    {
        return filled($sent->reviewReplyState)
            ? ['platform_created_at' => $sent->platformCreatedAt, 'meta' => $sent->meta]
            : [];
    }

    private function findEcho(InboxMessage $message, string $hash): ?InboxMessage
    {
        return InboxMessage::query()
            ->where('social_account_id', $message->social_account_id)
            ->where('platform_message_hash', $hash)
            ->where('id', '!=', $message->id)
            ->first();
    }

    public function failed(?Throwable $exception): void
    {
        $message = InboxMessage::query()->find($this->messageId);

        if (! $message || $message->delivery_status !== DeliveryStatus::Sending) {
            return;
        }

        $message->forceFill([
            'delivery_status' => DeliveryStatus::Failed,
            'delivery_error' => $this->deliveryErrorAfterFailure($message),
        ])->save();

        self::broadcastChange($message);
    }

    private function markFailed(InboxMessage $message, ?Throwable $exception, DeliveryError $error = DeliveryError::Failed): void
    {
        $account = $message->socialAccount;

        $message->forceFill([
            'delivery_status' => DeliveryStatus::Failed,
            'delivery_error' => $error,
        ])->save();

        if ($exception instanceof TokenExpiredException) {
            $account?->markAsTokenExpired($exception->getMessage());
        } elseif ($exception && ! $exception instanceof PlatformUnavailableException
            && ! ($exception instanceof SocialPublishException && $exception->isLimit())) {
            RedactedError::report($exception);
        }

        self::broadcastChange($message);
    }

    private static function broadcastChange(InboxMessage $message): void
    {
        $conversation = InboxConversation::query()->find($message->inbox_conversation_id);

        if ($conversation) {
            InboxUpdated::dispatch($conversation->workspace_id, $conversation->id);
        }
    }
}
