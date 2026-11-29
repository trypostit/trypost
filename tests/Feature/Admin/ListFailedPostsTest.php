<?php

declare(strict_types=1);

use App\Actions\Post\ListFailedPosts;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Models\SocialAccount;

test('the unknown category count matches the filtered list for the selected platforms', function () {
    $owner = workspaceOwner();
    $channel = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X]);
    $otherChannel = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::TikTok]);

    $unknown = collect([null, ['category' => null], ['category' => 'unknown'], ['category' => 'review_unconfirmed']])
        ->map(fn (?array $context): Post => Post::factory()->forAccount($channel)->failed()
            ->create(['user_id' => $owner->id, 'error_context' => $context]));
    $unknown->last()->markPublicationRejected('network-id', null, 'Review was not confirmed', ['category' => 'review_unconfirmed']);

    Post::factory()->forAccount($channel)->failed()
        ->create(['user_id' => $owner->id, 'error_context' => ['category' => 'rate_limit']]);
    Post::factory()->forAccount($otherChannel)->failed()
        ->create(['user_id' => $owner->id, 'error_context' => null]);
    Post::factory()->forAccount($channel)->published()->create(['user_id' => $owner->id]);

    expect(ListFailedPosts::categoryCounts([Platform::X]))->toBe(['unknown' => 4, 'rate_limit' => 1])
        ->and(ListFailedPosts::execute([Platform::X], ErrorCategory::Unknown)->pluck('id')->all())
        ->toEqualCanonicalizing($unknown->pluck('id')->all());
});
