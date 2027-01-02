<?php

declare(strict_types=1);

use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Exceptions\Social\LinkedInPublishException;
use App\Exceptions\TokenExpiredException;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\LinkCard\LinkCardFetcher;
use App\Services\Social\LinkCard\LinkCardMetadata;
use App\Services\Social\LinkedInPagePublisher;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);

    $this->socialAccount = SocialAccount::factory()->linkedinPage()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '123456',
        'username' => 'testcompany',
        'token_expires_at' => now()->addDays(60),
        'meta' => [
            'organization_id' => '123456',
            'admin_user_id' => 'user123',
            'admin_name' => 'John Doe',
        ],
    ]);

    $this->post = Post::factory()->forAccount($this->socialAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Hello from our LinkedIn Page!',
        'content_type' => ContentType::LinkedInPagePost,
    ]);
    $this->post->setRelation('socialAccount', $this->socialAccount);

    $this->publisher = new LinkedInPagePublisher;
});

test('linkedin page publisher can publish text-only post', function (): void {
    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result)->toHaveKey('id');
    expect($result)->toHaveKey('url');
    expect($result['id'])->toBe('urn:li:share:1234567890');
    expect($result['url'])->toBe('https://www.linkedin.com/feed/update/urn:li:share:1234567890');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/rest/posts')
            && $request['author'] === 'urn:li:organization:123456'
            && $request['commentary'] === 'Hello from our LinkedIn Page!'
            && $request['visibility'] === 'PUBLIC';
    });
});

test('linkedin page publisher uses organization urn', function (): void {
    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        return $request['author'] === 'urn:li:organization:123456';
    });
});

test('linkedin page publisher throws exception when organization id missing', function (): void {
    Http::fake();
    $this->socialAccount->update(['meta' => []]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'LinkedIn Page organization ID not configured');

    // Fail-fast: the missing org id must abort before any LinkedIn request.
    Http::assertNothingSent();
});

test('linkedin page publisher uses correct headers', function (): void {
    config(['trypost.platforms.linkedin-page.api_version' => '202612']);

    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    [$request] = Http::recorded()->sole();

    expect($request->header('LinkedIn-Version'))->toBe(['202612'])
        ->and($request->header('X-Restli-Protocol-Version'))->toBe(['2.0.0'])
        ->and($request->header('Authorization')[0])->toStartWith('Bearer ');
});

test('linkedin page publisher throws exception on api error', function (): void {
    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response([
            'message' => 'Invalid request',
            'status' => 400,
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class);
});

test('linkedin page publisher throws token expired exception on auth error after retry', function (): void {
    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response([
            'code' => 'EXPIRED_ACCESS_TOKEN',
            'message' => 'The token used in the request has expired',
        ], 401),
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'The refresh token is invalid',
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class);
});

test('linkedin page publisher refreshes token when expired', function (): void {
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);

    Http::fake([
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 5184000,
        ], 200),
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'oauth/v2/accessToken');
    });

    $this->socialAccount->refresh();
    expect($this->socialAccount->access_token)->toBe('new-access-token');
});

test('linkedin page publisher throws exception when no refresh token available', function (): void {
    $this->socialAccount->update([
        'token_expires_at' => now()->subHour(),
        'refresh_token' => null,
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class, 'No refresh token available for LinkedIn Page account');
});

test('linkedin page publisher throws TokenExpiredException when refresh_token is rejected', function (): void {
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);

    Http::fake([
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'The refresh token is invalid',
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class, 'The refresh token is invalid');
});

test('linkedin page publisher handles empty content', function (): void {
    $this->post->update(['content' => '']);

    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:1234567890');

    Http::assertSent(function ($request) {
        return $request['commentary'] === '';
    });
});

test('linkedin page publisher builds feed url from the post id regardless of username', function (?string $username): void {
    $this->socialAccount->update(['username' => $username]);

    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['url'])->toBe('https://www.linkedin.com/feed/update/urn:li:share:1234567890');
})->with([
    'username present' => ['testcompany'],
    'username missing' => [null],
]);

test('linkedin page publisher returns a null url when the response has no post id', function (): void {
    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['url'])->toBeNull();
});

test('linkedin page publisher can publish post with image using organization urn', function (): void {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/OrgFake';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'image' => 'urn:li:image:OrgFakeImageUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:9999999999']);
        }

        // Media download fallback
        return Http::response('fake-image-content', 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:9999999999');
    expect($result['url'])->toBe('https://www.linkedin.com/feed/update/urn:li:share:9999999999');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/images'));

    // Assert the post was created with organization URN as author
    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && ($request['author'] ?? '') === 'urn:li:organization:123456'
        && isset($request['content']['media']['id'])
    );
});

test('linkedin page publisher publishes a multi-image carousel with image ids under the organization', function (): void {
    $this->post->update([
        'media' => [
            ['id' => 'm1', 'path' => 'media/c1.jpg', 'url' => 'https://example.com/c1.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'c1.jpg'],
            ['id' => 'm2', 'path' => 'media/c2.jpg', 'url' => 'https://example.com/c2.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'c2.jpg'],
        ],
    ]);

    $imageUrns = ['urn:li:image:OrgCarousel1', 'urn:li:image:OrgCarousel2'];
    $uploadUrls = ['https://www.linkedin.com/dms/upload/org/1', 'https://www.linkedin.com/dms/upload/org/2'];
    $initCount = 0;

    Http::fake(function ($request) use ($imageUrns, $uploadUrls, &$initCount) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            $idx = $initCount % 2;
            $initCount++;

            return Http::response(['value' => ['uploadUrl' => $uploadUrls[$idx], 'image' => $imageUrns[$idx]]], 200);
        }

        foreach ($uploadUrls as $uploadUrl) {
            if ($url === $uploadUrl) {
                return Http::response(null, 201);
            }
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:orgcarousel']);
        }

        return Http::response('fake-image-content', 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:orgcarousel');
    expect($result['url'])->toBe('https://www.linkedin.com/feed/update/urn:li:share:orgcarousel');

    // Org carousel must author as the organization and send image URNs under `id` (not `media`).
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }
        $data = $request->data();
        $images = data_get($data, 'content.multiImage.images');

        return data_get($data, 'author') === 'urn:li:organization:123456'
            && is_array($images)
            && count($images) === 2
            && data_get($images, '0.id') === 'urn:li:image:OrgCarousel1'
            && ! array_key_exists('media', $images[0]);
    });
});

test('linkedin page publisher can publish a document (pdf carousel) using organization urn', function (): void {
    $this->post->update([
        'content_type' => ContentType::LinkedInPagePost,
        'meta' => ['document_title' => 'Company Deck'],
    ]);
    $this->post->update([
        'media' => [
            [
                'id' => 'doc-media-1',
                'path' => 'media/2026-01/company-deck.pdf',
                'url' => 'https://example.com/media/2026-01/company-deck.pdf',
                'mime_type' => 'application/pdf',
                'original_filename' => 'company-deck.pdf',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms-uploads/document/org/0';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/documents') && str_contains($url, 'initializeUpload')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'document' => 'urn:li:document:OrgDocUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/documents/')) {
            return Http::response(['status' => 'AVAILABLE'], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:orgdoc999']);
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:orgdoc999');
    expect($result['url'])->toBe('https://www.linkedin.com/feed/update/urn:li:share:orgdoc999');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/documents') && str_contains($request->url(), 'initializeUpload'));
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        return ($request['author'] ?? '') === 'urn:li:organization:123456'
            && data_get($request->data(), 'content.media.id') === 'urn:li:document:OrgDocUrn'
            && data_get($request->data(), 'content.media.title') === 'Company Deck';
    });
});

test('linkedin page publisher throws and does not post when document processing fails', function (): void {
    $this->post->update(['content_type' => ContentType::LinkedInPagePost]);
    $this->post->update([
        'media' => [[
            'id' => 'doc-media-1', 'path' => 'media/2026-01/company-deck.pdf',
            'url' => 'https://example.com/media/2026-01/company-deck.pdf',
            'mime_type' => 'application/pdf', 'original_filename' => 'company-deck.pdf',
        ]],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms-uploads/document/org/fail';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/documents') && str_contains($url, 'initializeUpload')) {
            return Http::response(['value' => ['uploadUrl' => $uploadUrl, 'document' => 'urn:li:document:OrgFail']], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/documents/')) {
            return Http::response(['status' => 'PROCESSING_FAILED'], 200);
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'LinkedIn Page document processing failed');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/posts'));
});

test('linkedin page publisher keeps links intact', function (): void {

    $this->post->update(['content' => 'New post: https://acme.com/blog']);

    $this->mock(LinkCardFetcher::class)->shouldReceive('fetch')->once()->andReturn(null);

    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && $request['commentary'] === 'New post: https://acme.com/blog');
});

test('linkedin page publisher sends the article card under the organization', function (): void {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: null,
        ));

    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:orgArticle',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && $request['author'] === 'urn:li:organization:123456'
        && $request['content']['article']['source'] === 'https://example.com/article'
        && $request['content']['article']['title'] === 'The Article');
});

test('a linkedin page thread posts its reply as a comment from the organization', function (): void {
    Http::fake([
        config('trypost.platforms.linkedin-page.api').'/rest/posts' => Http::response(null, 201, ['x-restli-id' => 'urn:li:share:123']),
        config('trypost.platforms.linkedin-page.api').'/v2/socialActions/*' => Http::response([], 201, ['x-restli-id' => '999']),
    ]);
    $this->post->update(['meta' => ['thread_replies' => ['Sign up at example.com']]]);

    $result = $this->publisher->publish($this->post->fresh());

    $request = Http::recorded(fn ($request) => str_contains($request->url(), '/v2/socialActions/'))->sole()[0];
    expect($result['thread_reply_ids'])->toBe(['999'])
        ->and($request->url())->toBe(config('trypost.platforms.linkedin-page.api').'/v2/socialActions/urn%3Ali%3Ashare%3A123/comments')
        ->and($request->data())->toBe([
            'actor' => 'urn:li:organization:123456',
            'object' => 'urn:li:share:123',
            'message' => ['text' => 'Sign up at example.com'],
        ]);
});

function fakeLinkedInPageRefusal(Closure $latestPosts): void
{
    $posts = config('trypost.platforms.linkedin-page.api').'/rest/posts';

    Http::fake([
        "{$posts}?*" => $latestPosts,
        $posts => Http::response(['message' => 'Content is a duplicate of urn:li:share:777', 'status' => 422], 422),
    ]);
}

function linkedInLatestPosts(int $createdSecondsAgo = 0, string $lifecycleState = 'PUBLISHED'): array
{
    return ['elements' => [
        ['id' => 'urn:li:share:777', 'lifecycleState' => $lifecycleState, 'createdAt' => now()->subSeconds($createdSecondsAgo)->getTimestampMs()],
        ['id' => 'urn:li:share:111', 'lifecycleState' => 'PUBLISHED', 'createdAt' => now()->subDay()->getTimestampMs()],
    ]];
}

test('a page post LinkedIn refuses after creating it is published', function (array $notReadyYet, int $createdSecondsAgo): void {
    Sleep::fake();
    $this->freezeTime();
    $latestPosts = Http::sequence([...$notReadyYet, Http::response(linkedInLatestPosts($createdSecondsAgo))]);
    fakeLinkedInPageRefusal($latestPosts(...));

    expect($this->publisher->publish($this->post))->toBe([
        'id' => 'urn:li:share:777',
        'url' => 'https://www.linkedin.com/feed/update/urn:li:share:777',
    ]);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->hasHeader('X-RestLi-Method', 'FINDER')
        && $request->data() === ['q' => 'author', 'author' => 'urn:li:organization:123456', 'count' => 10, 'sortBy' => 'CREATED']);
    Sleep::assertSleptTimes(count($notReadyYet));
})->with([
    'found at once' => [[], 0],
    'found after it finishes' => [fn () => [Http::response(['elements' => []]), Http::response(linkedInLatestPosts(lifecycleState: 'PROCESSING'))], 0],
    'created while the LinkedIn clock is behind' => [[], 1],
    'created while the LinkedIn clock is ahead' => [[], -1],
]);

test('a page post LinkedIn refuses stays unconfirmed unless a post created with it is found', function (Closure $latestPosts, int $lookups): void {
    Sleep::fake();
    $this->freezeTime();
    fakeLinkedInPageRefusal($latestPosts);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(LinkedInPublishException::class, __('posts.errors.linkedin.post_refused'));

    expect(PublishCheckpoint::linkedInPostIsUnconfirmed($this->post->fresh()->error_context))->toBeTrue();
    Http::assertSentCount(1 + $lookups);
})->with([
    'only an older post' => [fn () => Http::response(linkedInLatestPosts(createdSecondsAgo: 3)), 3],
    'only a later post' => [fn () => Http::response(linkedInLatestPosts(createdSecondsAgo: -3)), 3],
    'no posts' => [fn () => Http::response(['elements' => []]), 3],
    'not allowed to read' => [fn () => Http::response(null, 403), 3],
    'no answer' => [fn () => Http::failedConnection(), 3],
]);

test('a page post is not published with the link of another post of the same page', function (array $other): void {
    Sleep::fake();
    $this->freezeTime();
    $samePage = SocialAccount::factory()->linkedinPage()->create(['platform_user_id' => $this->socialAccount->platform_user_id]);
    Post::factory()->forAccount($samePage)->create()->writePublication($other);
    fakeLinkedInPageRefusal(fn () => Http::response(linkedInLatestPosts()));

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(LinkedInPublishException::class, __('posts.errors.linkedin.post_refused'));
})->with([
    'already published' => [['publish_status' => PublishStatus::Published, 'platform_post_id' => 'urn:li:share:777']],
    'live without its comment' => [['publish_status' => PublishStatus::Failed, 'error_context' => [ThreadProgress::KEY => [['hash' => 'root', 'id' => 'urn:li:share:777']]]]],
    'still going out' => [['publish_status' => PublishStatus::Publishing, 'error_context' => [PublishCheckpoint::LINKEDIN_POST_PENDING => true]]],
    'failed without confirmation' => [['publish_status' => PublishStatus::Failed, 'error_context' => [PublishCheckpoint::LINKEDIN_POST_PENDING => true]]],
]);

test('an unrelated post does not hold back a page post LinkedIn refused after creating it', function (string $page, int $minutesAgo, array $other): void {
    $this->travel(-$minutesAgo)->minutes();
    $account = SocialAccount::factory()->linkedinPage()->create(['platform_user_id' => $page]);
    Post::factory()->forAccount($account)->create()->writePublication($other);
    $this->travelBack();
    $this->freezeTime();
    fakeLinkedInPageRefusal(fn () => Http::response(linkedInLatestPosts()));

    expect($this->publisher->publish($this->post)['id'])->toBe('urn:li:share:777');
})->with([
    'unconfirmed on another page' => ['999', 0, ['publish_status' => PublishStatus::Failed, 'error_context' => [PublishCheckpoint::LINKEDIN_POST_PENDING => true]]],
    'unconfirmed long before' => ['123456', 11, ['publish_status' => PublishStatus::Failed, 'error_context' => [PublishCheckpoint::LINKEDIN_POST_PENDING => true]]],
    'just published' => ['123456', 0, ['publish_status' => PublishStatus::Published, 'platform_post_id' => 'urn:li:share:555']],
    'just published without its comment' => ['123456', 0, ['publish_status' => PublishStatus::Failed, 'error_context' => [ThreadProgress::KEY => [['hash' => 'root', 'id' => 'urn:li:share:555']]]]],
]);

test('a page post LinkedIn refused after creating it is found behind another one published with it', function (): void {
    $this->freezeTime();
    Post::factory()->forAccount($this->socialAccount)->create()
        ->writePublication(['publish_status' => PublishStatus::Published, 'platform_post_id' => 'urn:li:share:888']);
    fakeLinkedInPageRefusal(fn () => Http::response(['elements' => [
        ['id' => 'urn:li:share:888', 'lifecycleState' => 'PUBLISHED', 'createdAt' => now()->getTimestampMs()],
        ...linkedInLatestPosts()['elements'],
    ]]));

    expect($this->publisher->publish($this->post)['id'])->toBe('urn:li:share:777');
});

test('a page post LinkedIn takes long to refuse is found from when it was sent', function (): void {
    $this->freezeTime();
    $posts = config('trypost.platforms.linkedin-page.api').'/rest/posts';
    Http::fake([
        "{$posts}?*" => fn () => Http::response(linkedInLatestPosts(createdSecondsAgo: 15)),
        $posts => function () {
            $this->travel(20)->seconds();

            return Http::response(null, 422);
        },
    ]);

    expect($this->publisher->publish($this->post)['id'])->toBe('urn:li:share:777');
});
