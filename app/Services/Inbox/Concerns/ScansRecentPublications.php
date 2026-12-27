<?php

declare(strict_types=1);

namespace App\Services\Inbox\Concerns;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\RecentPublicationsCursor;
use App\Enums\Analytics\PublicationContentType;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\TokenExpiredException;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\PublicationHistoryCollectorFactory;
use App\Services\Inbox\InboxSyncBudget;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

trait ScansRecentPublications
{
    private const int MAX_PUBLICATIONS = 100;

    /**
     * Reads the comments of every recent publication, newest first. When the
     * poll budget runs out after a publication, it returns what it read and a
     * cursor that resumes after that publication; the scan after a complete
     * one starts from the newest again.
     *
     * @param  Closure(DiscoveredPublication): list<IncomingMessage>  $read
     */
    protected function scanPublications(SocialAccount $account, ?string $cursor, CarbonImmutable $since, Closure $read): InboxSyncRead
    {
        $pending = self::publicationsAfter($this->recentPublications($account, $since), RecentPublicationsCursor::from($cursor));
        $messages = [];

        foreach ($pending as $index => $publication) {
            $messages = [...$messages, ...$this->publicationComments($account, $publication, $read)];

            if ($index < $pending->count() - 1 && app(InboxSyncBudget::class)->isExhausted()) {
                return InboxSyncRead::stoppedAtBudget($messages, RecentPublicationsCursor::resumeAfter($publication->providerPostId)->toString());
            }
        }

        return InboxSyncRead::caughtUp($messages, RecentPublicationsCursor::caughtUp(CarbonImmutable::now())->toString());
    }

    /**
     * A publication Graph no longer shows is skipped, as long as the account
     * itself still reads, so one deleted post never fails every scan.
     *
     * @param  Closure(DiscoveredPublication): list<IncomingMessage>  $read
     * @return list<IncomingMessage>
     */
    private function publicationComments(SocialAccount $account, DiscoveredPublication $publication, Closure $read): array
    {
        try {
            return $read($publication);
        } catch (SocialPublishException $exception) {
            if ($this->skipsMissingItem($account, $account->platform->graphApiUrl(), $exception)) {
                return [];
            }

            throw $exception;
        }
    }

    /**
     * The publications after the one a stopped scan read last, or all of
     * them when that one is no longer listed.
     *
     * @param  list<DiscoveredPublication>  $publications
     * @return Collection<int, DiscoveredPublication>
     */
    private static function publicationsAfter(array $publications, RecentPublicationsCursor $cursor): Collection
    {
        if (blank($cursor->resumeAfter)) {
            return collect($publications)->values();
        }

        $position = collect($publications)->search(fn (DiscoveredPublication $publication): bool => $publication->providerPostId === $cursor->resumeAfter);

        if ($position === false) {
            return collect($publications)->values();
        }

        return collect($publications)->slice($position + 1)->values();
    }

    /** @return list<DiscoveredPublication> */
    protected function recentPublications(SocialAccount $account, CarbonImmutable $since): array
    {
        $collector = app(PublicationHistoryCollectorFactory::class)->for($account);
        $found = [];
        $cursor = null;

        try {
            do {
                $page = $collector->page($account, $cursor, $since);
                $found = [...$found, ...$page->publications];
                $cursor = $page->nextCursor;
            } while (filled($cursor) && ! $page->providerExhausted && count($found) < self::MAX_PUBLICATIONS);
        } catch (AnalyticsCollectionException $exception) {
            throw match ($exception->category) {
                'authentication' => new TokenExpiredException($exception->getMessage()),
                'rate_limited', 'transient', 'delayed' => new PlatformUnavailableException($exception->getMessage()),
                default => $exception,
            };
        }

        return collect($found)
            ->filter(fn (DiscoveredPublication $publication): bool => $publication->contentType !== PublicationContentType::Story
                && $publication->publishedAt->gte($since))
            ->take(self::MAX_PUBLICATIONS)
            ->values()
            ->all();
    }

    protected function subjectFrom(DiscoveredPublication $publication): IncomingSubject
    {
        $thumbnail = data_get($publication->previewMetadata, 'thumbnail_url');

        return new IncomingSubject(
            platformId: $publication->providerPostId,
            text: $publication->excerpt,
            media: filled($thumbnail) ? [['type' => 'image', 'url' => (string) $thumbnail]] : [],
            url: $publication->permalink,
            publishedAt: $publication->publishedAt,
            remoteId: $publication->providerPostId,
            publication: $publication,
        );
    }
}
