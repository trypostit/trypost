<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\DirectMessageContent;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\InboxView;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\PostsFilter;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Inbox\ResolveScope;
use App\Enums\Inbox\ReviewReplyState;
use App\Enums\Inbox\ScoreLevel;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Enums\Inbox\SyncError;
use App\Enums\Post\Origin;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

test('every inbox value of the frontend is a case of the PHP enum it mirrors, in the same order', function (): void {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('node is unavailable');
    }

    $process = (new Process([
        $node,
        base_path('tests/fixtures/inbox-enums-harness.ts'),
        resource_path('js/types/app/inbox.ts'),
    ]))->mustRun();

    $frontend = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    $values = fn (string $enum): array => array_column($enum::cases(), 'value');

    expect($frontend)->toBe([
        'origins' => $values(Origin::class),
        'views' => $values(InboxView::class),
        'tabs' => $values(InboxTab::class),
        'conversationKinds' => $values(ConversationKind::class),
        'directions' => $values(MessageDirection::class),
        'reviewReplyStates' => $values(ReviewReplyState::class),
        'replyLengthUnits' => $values(ReplyLengthUnit::class),
        'deliveryStatuses' => $values(DeliveryStatus::class),
        'deliveryErrors' => $values(DeliveryError::class),
        'statusFilters' => $values(StatusFilter::class),
        'sorts' => $values(Sort::class),
        'postsFilters' => $values(PostsFilter::class),
        'dateRanges' => $values(InboxDateRange::class),
        'resolveScopes' => $values(ResolveScope::class),
        'directContentTypes' => $values(DirectMessageContent::class),
        'syncErrorCategories' => collect($values(SyncError::class))->reject(fn (string $value): bool => $value === SyncError::Unfunded->value)->values()->all(),
        'scoreLevels' => $values(ScoreLevel::class),
    ]);
});
