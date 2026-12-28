<?php

declare(strict_types=1);

namespace App\Jobs\Inbox;

use App\Actions\Inbox\ImportInboxConversationPost;
use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Exceptions\Inbox\InboxPostUnavailableException;
use App\Features\Inbox;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\SocialAccount;
use App\Support\Inbox\PlatformIdHash;
use App\Support\Inbox\RedactedError;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Imports the post pending comments are under, then stores them under it.
 * A post the network does not return yet is tried again with backoff; after
 * MAX_ATTEMPTS its comments are dropped and the failure reported once.
 */
class ImportInboxPost implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const int MAX_ATTEMPTS = 5;

    /** @var list<int> seconds before each new attempt */
    public const array BACKOFF = [60, 300, 1800, 7200];

    private const int MAX_ROUNDS = 3;

    public int $tries = self::MAX_ATTEMPTS;

    public int $timeout = 120;

    public int $uniqueFor = 43200;

    public function __construct(public string $socialAccountId, public string $platformPostId)
    {
        $this->onQueue('inbox');
    }

    public function uniqueId(): string
    {
        $postHash = PlatformIdHash::of($this->platformPostId);

        return "{$this->socialAccountId}:{$postHash}";
    }

    public function handle(): void
    {
        $account = SocialAccount::query()->with('workspace.account.subscriptions')->find($this->socialAccountId);

        if (! $account?->workspace?->account?->features()->active(Inbox::class)) {
            return;
        }

        $pending = $this->pendingMessages();

        if ($pending->isEmpty()) {
            return;
        }

        try {
            ImportInboxConversationPost::execute($account, self::mostInformativeSubject($pending));
        } catch (InboxPostUnavailableException $exception) {
            $this->retryOrGiveUp($pending, $exception, $exception->isFinal);

            return;
        } catch (Throwable $exception) {
            $this->retryOrGiveUp($pending, $exception, false);

            return;
        }

        for ($round = 0; $round < self::MAX_ROUNDS && $pending->isNotEmpty(); $round++) {
            UpsertInboxMessages::execute($account, $pending->map(fn (InboxPendingMessage $row): IncomingMessage => $row->incomingMessage())->values()->all());
            $pending->each(fn (InboxPendingMessage $row) => self::forgetStored($row));
            $pending = $this->pendingMessages();
        }
    }

    /**
     * A row is dropped only once its message is in the inbox, and only while
     * no newer delivery replaced it meanwhile.
     */
    private static function forgetStored(InboxPendingMessage $row): void
    {
        $isStored = InboxMessage::query()
            ->where('social_account_id', $row->social_account_id)
            ->where('platform_message_hash', $row->platform_message_hash)
            ->exists();

        if (! $isStored) {
            return;
        }

        InboxPendingMessage::query()->whereKey($row->getKey())->where('observed_at', $row->observed_at)->delete();
    }

    /** @return Collection<int, InboxPendingMessage> */
    private function pendingMessages(): Collection
    {
        return InboxPendingMessage::query()
            ->forPost($this->socialAccountId, $this->platformPostId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The read that told the most about the post: the publication a poll
     * listed, else one that carries the post's time.
     *
     * @param  Collection<int, InboxPendingMessage>  $pending
     */
    private static function mostInformativeSubject(Collection $pending): IncomingSubject
    {
        $subjects = $pending->map(fn (InboxPendingMessage $row): IncomingSubject => $row->incomingMessage()->subject);

        return $subjects->first(fn (IncomingSubject $subject): bool => filled($subject->publication))
            ?? $subjects->first(fn (IncomingSubject $subject): bool => filled($subject->publishedAt))
            ?? $subjects->first();
    }

    /** @param Collection<int, InboxPendingMessage> $pending */
    private function retryOrGiveUp(Collection $pending, Throwable $exception, bool $isFinal): void
    {
        if ($isFinal || $this->attempts() >= self::MAX_ATTEMPTS) {
            $this->giveUp($pending, $exception, $isFinal);

            return;
        }

        $this->release(data_get(self::BACKOFF, $this->attempts() - 1, Arr::last(self::BACKOFF)));
    }

    /** @param Collection<int, InboxPendingMessage> $pending */
    private function giveUp(Collection $pending, Throwable $exception, bool $isFinal): void
    {
        InboxPendingMessage::query()->forPost($this->socialAccountId, $this->platformPostId)->delete();

        if (! $isFinal) {
            RedactedError::report(new InboxPostUnavailableException(
                "Dropped {$pending->count()} inbox comments: their post {$this->platformPostId} could not be imported after {$this->attempts()} attempts. {$exception->getMessage()}",
                previous: $exception,
            ));
        }
    }
}
