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
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Post\Origin;
use App\Events\InboxUpdated;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Exceptions\Inbox\HasDeliveryError;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\PublishedNothing;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\TokenExpiredException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Features\Inbox;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\PaysPerRequest;
use App\Services\Inbox\Contracts\SendsDirectMessages;
use App\Services\Inbox\Contracts\SendsReplies;
use App\Services\Inbox\InboxDrivers;
use App\Support\Inbox\DeliveryAttempt;
use App\Support\Inbox\PlatformIdHash;
use App\Support\Inbox\RedactedError;
use Closure;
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

    public function __construct(public string $messageId, public OutboundMessageKind $kind)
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

        $attempt = app(DeliveryAttempt::class);

        try {
            if (! $driver) {
                throw new PlatformUnavailableException('No inbox driver available for this reply.');
            }

            if (! $account->workspace->account->features()->active(Inbox::class)) {
                throw new PlatformUnavailableException('The inbox is not available for this account.');
            }

            $sent = $this->sendWatchingDelivery($driver, $message, $attempt);
        } catch (Throwable $exception) {
            $this->markSendFailed($message, $exception, $attempt);

            return;
        }

        if (blank($sent->platformMessageId)) {
            $this->markKnownFailure($message, DeliveryError::Unconfirmed);

            return;
        }

        try {
            $outbound = $this->storeSentMessage($message, $sent);
        } catch (Throwable $exception) {
            $this->markFailure($message, $exception, $this->deliveryErrorAfterFailure($message));

            return;
        }

        MarkInboxThreadAnswered::execute($outbound);

        $conversation = InboxConversation::query()->find($outbound->inbox_conversation_id);

        if ($conversation) {
            RecountInboxConversation::execute($conversation);
            InboxUpdated::dispatch($conversation);
        }
    }

    /**
     * X reports its own writes (PaysPerRequest); every other network's
     * writes (SendsReplies, SendsDirectMessages) are followed over HTTP by
     * DeliveryAttempt.
     */
    private function sendWatchingDelivery(InboxDriver $driver, InboxMessage $message, DeliveryAttempt $attempt): SentMessage
    {
        $markAttempted = fn () => self::markAttempted($message);

        if ($driver instanceof PaysPerRequest) {
            return $this->sendPaid($driver, $message, $markAttempted);
        }

        $attempt->watch($markAttempted, $message->id);

        try {
            return $this->send($driver, $message);
        } finally {
            $attempt->stop();
        }
    }

    /**
     * A stamp that could not be saved is taken back, so saving the failure
     * after it never records an attempt that did not happen.
     */
    private static function markAttempted(InboxMessage $message): void
    {
        try {
            $message->forceFill(['delivery_attempted_at' => now()])->save();
        } catch (Throwable $exception) {
            $message->forceFill(['delivery_attempted_at' => $message->getOriginal('delivery_attempted_at')]);

            throw $exception;
        }
    }

    private function send(InboxDriver $driver, InboxMessage $message): SentMessage
    {
        return match ($this->kind) {
            OutboundMessageKind::Reply => $this->replyingDriver($driver)->reply($message->socialAccount, $this->replyParent($message), $message->body),
            OutboundMessageKind::DirectMessage => $this->sendDirectMessage($driver, $message),
        };
    }

    /**
     * @param  Closure(): void  $markAttempted
     */
    private function sendPaid(InboxDriver&PaysPerRequest $driver, InboxMessage $message, Closure $markAttempted): SentMessage
    {
        return match ($this->kind) {
            OutboundMessageKind::Reply => $driver->replyPaid($message->socialAccount, $this->replyParent($message), $message->body, $markAttempted),
            OutboundMessageKind::DirectMessage => $driver->sendDirectMessagePaid(
                $message->socialAccount,
                $message->conversation,
                $this->directMessageDriver($driver, $message)->directMessageText($message->conversation, $message->body),
                $markAttempted,
            ),
        };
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
        if ($exception instanceof HasDeliveryError) {
            $this->markKnownFailure($message, $exception->deliveryError());

            return;
        }

        if ($exception instanceof InsufficientBalanceException) {
            $this->markKnownFailure($message, DeliveryError::InsufficientBalance);

            return;
        }

        if ($exception instanceof PublishedNothing) {
            $this->markFailure($message, $exception, DeliveryError::Failed);

            return;
        }

        if ($attempt->mayHaveDelivered()) {
            $this->markFailure($message, $exception, DeliveryError::Unconfirmed);

            return;
        }

        $this->markFailure($message, $exception, DeliveryError::Failed);
    }

    private function replyingDriver(InboxDriver $driver): SendsReplies
    {
        if (! $driver instanceof SendsReplies) {
            throw new PlatformUnavailableException('This network takes no reply from TryPost.');
        }

        return $driver;
    }

    private function sendDirectMessage(InboxDriver $driver, InboxMessage $message): SentMessage
    {
        $directMessages = $this->directMessageDriver($driver, $message);

        if (! $directMessages instanceof SendsDirectMessages) {
            throw new DirectMessagesUnavailableException;
        }

        return $directMessages->sendDirectMessage($message->socialAccount, $message->conversation, $directMessages->directMessageText($message->conversation, $message->body));
    }

    private function directMessageDriver(InboxDriver $driver, InboxMessage $message): DirectMessageDriver
    {
        $account = $message->socialAccount;

        if (! $driver instanceof DirectMessageDriver
            || ! $account->platform->isInboxKindEnabled(ConversationKind::DirectMessage)
            || ! $account->hasInboxAccessFor(ConversationKind::DirectMessage)) {
            throw new DirectMessagesUnavailableException;
        }

        SendInboxDirectMessage::assertWindowOpen($message->conversation);

        return $driver;
    }

    private function replyParent(InboxMessage $message): InboxMessage
    {
        if (! $message->parent) {
            throw new PlatformUnavailableException('The message this reply answers is gone.');
        }

        return $message->parent;
    }

    private function storeSentMessage(InboxMessage $message, SentMessage $sent): InboxMessage
    {
        $hash = PlatformIdHash::of($sent->platformMessageId);

        $echo = $this->findEcho($message, $hash);

        if (! $echo) {
            try {
                DB::transaction(fn () => $message->forceFill([
                    'platform_message_id' => $sent->platformMessageId,
                    'platform_url' => $sent->platformUrl,
                    'platform_created_at' => $sent->platformCreatedAt,
                    'reply_target' => $sent->replyTarget,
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
        if (blank($sent->reviewReplyState)) {
            return [];
        }

        return ['platform_created_at' => $sent->platformCreatedAt, 'policy_violation' => null];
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

        $this->markKnownFailure($message, $this->deliveryErrorAfterFailure($message));
    }

    private function markKnownFailure(InboxMessage $message, DeliveryError $error): void
    {
        $this->saveFailure($message, $error);
        self::broadcastChange($message);
    }

    private function markFailure(InboxMessage $message, Throwable $exception, DeliveryError $error): void
    {
        $this->saveFailure($message, $error);
        $this->reportFailure($message, $exception);
        self::broadcastChange($message);
    }

    private function saveFailure(InboxMessage $message, DeliveryError $error): void
    {
        $message->forceFill([
            'delivery_status' => DeliveryStatus::Failed,
            'delivery_error' => $error,
        ])->save();
    }

    private function reportFailure(InboxMessage $message, Throwable $exception): void
    {
        if ($exception instanceof TokenExpiredException) {
            $message->socialAccount->markAsTokenExpired($exception->getMessage());

            return;
        }

        if ($exception instanceof PlatformUnavailableException) {
            return;
        }

        if ($exception instanceof SocialPublishException && $exception->isLimit()) {
            return;
        }

        RedactedError::report($exception);
    }

    private static function broadcastChange(InboxMessage $message): void
    {
        $conversation = InboxConversation::query()->find($message->inbox_conversation_id);

        if ($conversation) {
            InboxUpdated::dispatch($conversation);
        }
    }
}
