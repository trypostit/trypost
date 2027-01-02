<?php

declare(strict_types=1);

use App\Dto\Inbox\ReplyTarget\BlueskyReplyTarget;
use App\Dto\Inbox\ReplyTarget\FacebookReplyTarget;
use App\Dto\Inbox\ReplyTarget\InstagramReplyTarget;
use App\Dto\Inbox\ReplyTarget\MastodonReplyTarget;
use App\Dto\Inbox\ReplyTarget\ReplyTarget;
use App\Dto\Inbox\ReplyTarget\ReplyTargetNetwork;

test('a reply target comes back as the same network target after being queued as json', function (ReplyTarget $target): void {
    $queued = json_decode(json_encode($target->toArray(), JSON_THROW_ON_ERROR), true);

    expect(ReplyTargetNetwork::targetFrom($queued))->toEqual($target);
})->with([
    'bluesky' => [new BlueskyReplyTarget('cid-1')],
    'facebook' => [new FacebookReplyTarget('post-7_c1')],
    'instagram caption' => [InstagramReplyTarget::caption('media-1')],
    'instagram comment' => [InstagramReplyTarget::comment('media-1', 'comment-1')],
    'instagram tag' => [InstagramReplyTarget::tagged('media-1')],
    'mastodon' => [new MastodonReplyTarget('unlisted', 'spoilers')],
]);

test('a payload without a known network is no reply target', function (array $data): void {
    expect(ReplyTargetNetwork::targetFrom($data))->toBeNull();
})->with([
    'empty' => [[]],
    'unknown network' => [['network' => 'myspace', 'cid' => 'x']],
]);
