<?php

declare(strict_types=1);

use App\Enums\Media\Type as MediaType;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\BlueskyPublishException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\TokenExpiredException;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Media\MediaOptimizer;
use App\Services\Social\BlueskyPublisher;
use App\Services\Social\LinkCard\LinkCardFetcher;
use App\Services\Social\LinkCard\LinkCardMetadata;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

function fakeBlueskyFacets(): void
{
    Http::fake([
        '*/xrpc/com.atproto.identity.resolveHandle*' => Http::response(['did' => 'did:plc:resolved']),
        '*/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ]),
    ]);
}

/**
 * @return array<string, mixed>
 */
function sentBlueskyRecord(): array
{
    return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'createRecord'))->sole()[0]['record'];
}

/**
 * @return list<string>
 */
function sentBlueskyFacets(): array
{
    $record = sentBlueskyRecord();

    return collect(data_get($record, 'facets', []))
        ->sortBy('index.byteStart')
        ->map(fn (array $facet): string => Str::after($facet['features'][0]['$type'], '#').' '.substr(
            $record['text'],
            $facet['index']['byteStart'],
            $facet['index']['byteEnd'] - $facet['index']['byteStart'],
        ))
        ->values()
        ->all();
}

/**
 * @return array<string, array{string, list<string>}>
 */
function blueskyLinkScenarios(): array
{
    return [
        'mention alone' => ['@alice.bsky.social', ['mention @alice.bsky.social']],
        'mention after a space' => ['Hi @alice.bsky.social', ['mention @alice.bsky.social']],
        'mention on a new line' => ["Hi\n@alice.bsky.social", ['mention @alice.bsky.social']],
        'mention with a custom domain' => ['Hi @nytimes.com', ['mention @nytimes.com']],
        'mention in parentheses' => ['Photo (@alice.bsky.social)', ['mention @alice.bsky.social']],
        'mention in brackets' => ['[@alice.bsky.social]', ['mention @alice.bsky.social']],
        'mention in straight quotes' => ['"@alice.bsky.social"', ['mention @alice.bsky.social']],
        'mention in curly quotes' => ['“@alice.bsky.social”', ['mention @alice.bsky.social']],
        'mention after a dot' => ['.@alice.bsky.social said', ['mention @alice.bsky.social']],
        'mention after a colon' => ['cc:@alice.bsky.social', ['mention @alice.bsky.social']],
        'mention after an em dash' => ['Great—@alice.bsky.social', ['mention @alice.bsky.social']],
        'mention signed with a hyphen' => ['Great quote -@alice.bsky.social', ['mention @alice.bsky.social']],
        'mention after an emoji' => ['👏@alice.bsky.social', ['mention @alice.bsky.social']],
        'mention after an emoji with a variation selector' => ['❤️@alice.bsky.social', ['mention @alice.bsky.social']],
        'mention after Japanese text' => ['ありがとう@alice.bsky.social', ['mention @alice.bsky.social']],
        'mention before punctuation' => ['Hi @alice.bsky.social.', ['mention @alice.bsky.social']],
        'mention before a possessive' => ["@alice.bsky.social's post", ['mention @alice.bsky.social']],
        'mentions split by a comma' => ['@alice.bsky.social,@bob.bsky.social', ['mention @alice.bsky.social', 'mention @bob.bsky.social']],
        'mentions split by a slash' => ['@alice.bsky.social/@bob.bsky.social', ['mention @alice.bsky.social', 'mention @bob.bsky.social']],
        'name without a domain' => ['Hi @alice', []],

        'email address' => ['Write to tips@nytimes.com', []],
        'email address with symbols' => ['first.last+news@nytimes.com', []],
        'email address ending in a digit' => ['tips24@nytimes.com', []],
        'email address ending in an underscore' => ['tips_@nytimes.com', []],
        'email address ending in a hyphen' => ['tips-@nytimes.com', []],
        'email address with an accent' => ['josé@nytimes.com', []],
        'email address with a combining accent' => ["jose\u{0301}@nytimes.com", []],
        'email address in Cyrillic' => ['почта@nytimes.com', []],
        'email address after mailto' => ['mailto:tips@nytimes.com', []],
        'email address next to a mention' => ['tips@nytimes.com or @alice.bsky.social', ['mention @alice.bsky.social']],
        'fediverse address' => ['Follow @alice@mastodon.social', []],
        'fediverse address with a dotted name' => ['Follow @john.me@mastodon.social', []],

        'handle in a link' => ['https://medium.com/@nytimes.com', ['link https://medium.com/@nytimes.com']],
        'handle in the query of a link' => ['https://acme.com/?by=@nytimes.com', ['link https://acme.com/?by=@nytimes.com']],
        'handle in a link without scheme' => ['Read medium.com/@nytimes.com', []],
        'fragment of a link' => ['https://acme.com/pricing#faq', ['link https://acme.com/pricing#faq']],
        'fragment of a link with a port' => ['https://acme.com:8080/docs#faq', ['link https://acme.com:8080/docs#faq']],
        'fragment in parentheses of a link' => ['https://acme.com/A_(#faq)', ['link https://acme.com/A_(#faq)']],
        'fragment of a link without scheme' => ['See acme.com/pricing#faq and acme.com#faq', []],
        'link glued to a hashtag' => ['#launch:https://acme.com', ['tag #launch', 'link https://acme.com']],
        'link between a mention and a hashtag' => ['🎉 @alice.bsky.social https://acme.com #ok', ['mention @alice.bsky.social', 'link https://acme.com', 'tag #ok']],

        'hashtag with an underscore' => ['Our #black_friday sale', ['tag #black_friday']],
        'hashtag with a hyphen' => ['Tips for #self-hosted apps', ['tag #self-hosted']],
        'hashtag with an accent' => ['Bom dia #café', ['tag #café']],
        'hashtag with an emoji' => ['#🔥', ['tag #🔥']],
        'hashtag starting with digits' => ['#1st and #2026-goals', ['tag #1st', 'tag #2026-goals']],
        'hashtag before punctuation' => ['Out now: #launch, #beta! #new_ #soon-', ['tag #launch', 'tag #beta', 'tag #new', 'tag #soon']],
        'hashtag before a possessive' => ["#AI's future", ['tag #AI']],
        'hashtag in parentheses' => ['(#v2-beta)', ['tag #v2-beta']],
        'hashtag in brackets' => ['[#tag]', ['tag #tag']],
        'hashtag in quotes' => ['"#tag"', ['tag #tag']],
        'hashtag after an emoji' => ['🔥#tag', ['tag #tag']],
        'hashtags split by commas' => ['#marketing,#sales,#ai', ['tag #marketing', 'tag #sales', 'tag #ai']],
        'hashtags split by a slash' => ['#dev/#ops', ['tag #dev', 'tag #ops']],
        'hashtags with a dot split by a slash' => ['#node.js/#react', ['tag #node', 'tag #react']],
        'hashtags with nothing between them' => ['#one#two', ['tag #one', 'tag #two']],
        'hashtag before a zero-width space' => ["#one\u{200B} two", ['tag #one']],
        'hashtag in a Japanese sentence' => ['#タグ、今日はいい天気です', ['tag #タグ']],
        'hashtag with the full-width sign' => ['＃タグ', ['tag ＃タグ']],
        'digits only' => ['We are #1 in 2026 #2026-2027', []],
        'keycap emoji' => ['Press #️⃣ now', []],
        'sign alone' => ['# title and #_', []],
        'hashtag at the length limit' => ['#'.str_repeat('a', 64), ['tag #'.str_repeat('a', 64)]],
        'hashtag over the length limit' => ['#'.str_repeat('a', 65).' #ok', ['tag #ok']],
        'hashtag over the byte limit' => ['#'.str_repeat('👨‍👩‍👧', 40).' #ok', ['tag #ok']],
    ];
}

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);

    $this->socialAccount = SocialAccount::factory()->bluesky()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'did:plc:testuser123',
        'username' => 'testuser.bsky.social',
    ]);

    $this->post = Post::factory()->forAccount($this->socialAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Hello from Bluesky!',
        'content_type' => ContentType::BlueskyPost,
    ]);
    $this->post->setRelation('socialAccount', $this->socialAccount);

    $this->publisher = new BlueskyPublisher;

    // Default: no link card. Card-specific tests override this mock.
    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->andReturn(null)
        ->byDefault();
});

test('bluesky publisher can publish text-only post', function (): void {
    Http::fake([
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result)->toHaveKey('id');
    expect($result)->toHaveKey('url');
    expect($result['id'])->toBe('3abc123xyz');
    expect($result['url'])->toContain('bsky.app/profile/testuser.bsky.social/post/3abc123xyz');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'createRecord')
            && $request['record']['text'] === 'Hello from Bluesky!';
    });
});

test('bluesky publisher parses URLs as facets', function (): void {
    $this->post->update(['content' => 'Check out https://example.com for more info!']);

    Http::fake([
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $record = $request['record'];

        return isset($record['facets'])
            && count($record['facets']) > 0
            && $record['facets'][0]['features'][0]['$type'] === 'app.bsky.richtext.facet#link';
    });
});

test('bluesky publisher parses hashtags as facets', function (): void {
    $this->post->update(['content' => 'Hello #bluesky #test']);

    Http::fake([
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $record = $request['record'];

        return isset($record['facets']) && count($record['facets']) >= 2;
    });
});

test('bluesky publisher strips trailing punctuation from URL facets', function (): void {
    $this->post->update(['content' => 'see https://example.com).']);

    Http::fake([
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $link = collect($request['record']['facets'] ?? [])
            ->first(fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#link');

        return $link
            && $link['features'][0]['uri'] === 'https://example.com'
            && $link['index']['byteEnd'] === $link['index']['byteStart'] + strlen('https://example.com');
    });
});

test('bluesky publisher keeps a closing paren that has a matching open paren', function (): void {
    $this->post->update(['content' => 'see https://en.wikipedia.org/wiki/Foo_(bar)']);

    Http::fake([
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $link = collect($request['record']['facets'] ?? [])
            ->first(fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#link');

        // The trailing ')' is part of the URL because it has a matching '('.
        return $link && $link['features'][0]['uri'] === 'https://en.wikipedia.org/wiki/Foo_(bar)';
    });
});

test('bluesky publisher links the mentions, hashtags and links of a text', function (string $content, array $expected): void {
    fakeBlueskyFacets();
    $this->post->update(['content' => $content]);

    $this->publisher->publish($this->post);

    expect(sentBlueskyFacets())->toBe($expected);
})->with(blueskyLinkScenarios());

test('the bluesky preview links what the publisher links', function (): void {
    $scenarios = collect(blueskyLinkScenarios());

    $previews = callTypeScript('lib/app/blueskyLinks', 'blueskyLinks', $scenarios->map(fn (array $scenario): array => [$scenario[0]])->values()->all());

    $linked = $scenarios->keys()->combine($previews)->map(
        fn (array $links): array => collect($links)->map(fn (array $link): string => "{$link['kind']} {$link['value']}")->all(),
    );

    expect($linked->all())->toBe($scenarios->map(
        fn (array $scenario): array => Arr::map($scenario[1], fn (string $facet): string => Str::replaceStart('mention ', 'tag ', $facet)),
    )->all());
});

test('bluesky publisher never looks up the domain of an email address or a link', function (): void {
    fakeBlueskyFacets();
    $this->post->update(['content' => 'tips@nytimes.com https://medium.com/@nytimes.com medium.com/@nytimes.com']);

    $this->publisher->publish($this->post);

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'resolveHandle'));
});

test('bluesky publisher sends the tag without its sign and the mention with its DID', function (): void {
    fakeBlueskyFacets();
    $this->post->update(['content' => '@alice.bsky.social #black_friday ＃タグ']);

    $this->publisher->publish($this->post);

    expect(collect(sentBlueskyRecord()['facets'])->pluck('features.0')->all())->toBe([
        ['$type' => 'app.bsky.richtext.facet#mention', 'did' => 'did:plc:resolved'],
        ['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'black_friday'],
        ['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'タグ'],
    ]);
});

test('a bluesky reply links its mentions and hashtags like a post', function (): void {
    fakeBlueskyFacets();
    $reference = ['uri' => 'at://did:plc:other/app.bsky.feed.post/1', 'cid' => 'bafyother'];

    $this->publisher->replyTo(
        $this->socialAccount,
        '.@alice.bsky.social write to tips@nytimes.com #black_friday',
        $reference,
        $reference,
    );

    expect(sentBlueskyFacets())->toBe(['mention @alice.bsky.social', 'tag #black_friday']);
});

test('bluesky publisher computes byte offsets after multibyte characters', function (): void {
    $this->post->update(['content' => 'Olá 🎉 #café']);

    Http::fake([
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $text = $request['record']['text'];
        $tag = collect($request['record']['facets'] ?? [])
            ->first(fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#tag');

        // byteStart must be the UTF-8 byte position of '#café', not its character index.
        return $tag
            && $tag['index']['byteStart'] === strpos($text, '#café')
            && $tag['index']['byteEnd'] === strpos($text, '#café') + strlen('#café');
    });
});

test('bluesky publisher resolves mentions to DIDs as facets', function (): void {
    $this->post->update(['content' => 'Shout out to @friend.bsky.social']);

    Http::fake([
        // Wildcard so the fake matches whichever endpoint resolveHandleToDid()
        // tries first (the account PDS, public AppView, or bsky.social) and the
        // test stays isolated from the configured service URL.
        '*/xrpc/com.atproto.identity.resolveHandle*' => Http::response([
            'did' => 'did:plc:friend456',
        ], 200),
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $record = $request->data()['record'] ?? null;

        if (! $record || ! isset($record['facets'])) {
            return false;
        }

        foreach ($record['facets'] as $facet) {
            $feature = $facet['features'][0];
            if ($feature['$type'] === 'app.bsky.richtext.facet#mention') {
                // The facet must carry the resolved DID, not the raw handle.
                return $feature['did'] === 'did:plc:friend456';
            }
        }

        return false;
    });
});

test('bluesky publisher skips mention facet when handle cannot be resolved', function (): void {
    $this->post->update(['content' => 'Shout out to @ghost.bsky.social']);

    Http::fake([
        '*/xrpc/com.atproto.identity.resolveHandle*' => Http::response(['error' => 'InvalidRequest'], 400),
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    // Post still publishes; the unresolved @handle stays as plain text.
    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('3abc123xyz');

    Http::assertSent(function ($request) {
        $record = $request->data()['record'] ?? null;

        if (! $record) {
            return false;
        }

        $hasMentionFacet = collect($record['facets'] ?? [])->contains(
            fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#mention'
        );

        return str_contains($record['text'], '@ghost.bsky.social') && ! $hasMentionFacet;
    });
});

test('bluesky publisher publishes as plain text when handle resolution errors', function (): void {
    $this->post->update(['content' => 'hi @friend.bsky.social']);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'resolveHandle')) {
            throw new ConnectionException('connection refused');
        }

        return Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200);
    });

    // A network error resolving the handle must degrade to plain text, not fail the post.
    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('3abc123xyz');

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $hasMention = collect($request['record']['facets'] ?? [])
            ->contains(fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#mention');

        return str_contains($request['record']['text'], '@friend.bsky.social') && ! $hasMention;
    });
});

test('bluesky publisher builds the post url from the configured web app host', function (): void {
    config(['trypost.platforms.bluesky.web_app' => 'https://custom.bsky.example']);

    Http::fake([
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['url'])->toBe('https://custom.bsky.example/profile/testuser.bsky.social/post/3abc123xyz');
});

test('bluesky publisher resolves some mentions and skips the unresolvable ones', function (): void {
    $this->post->update(['content' => 'cc @good.bsky.social and @bad.bsky.social']);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'resolveHandle')) {
            // `good` resolves; `bad` answers 200 without a DID — treated as
            // unresolvable, exercising the str_starts_with('did:') guard.
            return str_contains($request->url(), 'good.bsky.social')
                ? Http::response(['did' => 'did:plc:good999'], 200)
                : Http::response([], 200);
        }

        return Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $record = $request->data()['record'] ?? null;

        if (! $record) {
            return false;
        }

        $mentions = collect($record['facets'] ?? [])
            ->filter(fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#mention');

        // Only the resolvable handle becomes a facet; the other stays plain text.
        return $mentions->count() === 1
            && $mentions->first()['features'][0]['did'] === 'did:plc:good999'
            && str_contains($record['text'], '@bad.bsky.social');
    });
});

test('bluesky publisher resolves a repeated handle only once', function (): void {
    $this->post->update(['content' => 'thanks @dup.bsky.social, really @dup.bsky.social']);

    Http::fake([
        '*/xrpc/com.atproto.identity.resolveHandle*' => Http::response(['did' => 'did:plc:dup789'], 200),
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    // The same handle appears twice but the per-post cache resolves it once.
    $resolveCalls = Http::recorded(fn ($request) => str_contains($request->url(), 'resolveHandle'))->count();
    expect($resolveCalls)->toBe(1);

    // Both occurrences still become mention facets carrying the DID.
    Http::assertSent(function ($request) {
        $record = $request->data()['record'] ?? null;

        if (! $record) {
            return false;
        }

        $mentions = collect($record['facets'] ?? [])
            ->filter(fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#mention');

        return $mentions->count() === 2
            && $mentions->every(fn ($facet) => $facet['features'][0]['did'] === 'did:plc:dup789');
    });
});

test('bluesky publisher attaches an uploaded image as an embed', function (): void {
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

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_test_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response([
                'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafkreiabc123'], 'mimeType' => 'image/jpeg', 'size' => 1024],
            ], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
                'cid' => 'bafyreiabc123',
            ], 200);
        }

        return Http::response(str_repeat('x', 1024), 200); // media download
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.images'
            && count($embed['images']) === 1
            && data_get($embed, 'images.0.image.ref.$link') === 'bafkreiabc123';
    });
});

test('bluesky publisher includes image alt text in the embed', function (): void {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
                'meta' => ['alt_text' => 'a red bike'],
            ],
        ],
    ]);

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_test_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response([
                'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafkreiabc123'], 'mimeType' => 'image/jpeg', 'size' => 1024],
            ], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
                'cid' => 'bafyreiabc123',
            ], 200);
        }

        return Http::response(str_repeat('x', 1024), 200); // media download
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        return data_get($request->data(), 'record.embed.images.0.alt') === 'a red bike';
    });
});

test('bluesky publisher sends the aspect ratio of every image that has its dimensions', function (array $meta, ?array $expected): void {
    $this->post->update([
        'media' => collect([1, 2])->map(fn (int $n): array => [
            'id' => "test-media-{$n}",
            'path' => "media/2026-01/test-image-{$n}.jpg",
            'url' => "https://example.com/media/2026-01/test-image-{$n}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "test-{$n}.jpg",
            'meta' => $meta,
        ])->all(),
    ]);

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_test_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response([
                'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafkreiabc123'], 'mimeType' => 'image/jpeg', 'size' => 1024],
            ], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
                'cid' => 'bafyreiabc123',
            ], 200);
        }

        return Http::response(str_repeat('x', 1024), 200); // media download
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) use ($expected) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $ratios = collect(data_get($request->data(), 'record.embed.images'))
            ->map(fn (array $image): ?array => $image['aspectRatio'] ?? null);

        return $ratios->count() === 2 && $ratios->every(fn (?array $ratio): bool => $ratio === $expected);
    });
})->with([
    'landscape' => [['width' => 1200, 'height' => 630], ['width' => 1200, 'height' => 630]],
    'portrait carousel slide' => [['width' => 1080, 'height' => 1350], ['width' => 1080, 'height' => 1350]],
    'no dimensions' => [['alt_text' => 'a red bike'], null],
    'zero height' => [['width' => 1200, 'height' => 0], null],
    'zero width' => [['width' => 0, 'height' => 630], null],
]);

test('bluesky publisher sends empty-string alt when none is set', function (): void {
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

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_test_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response([
                'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafkreiabc123'], 'mimeType' => 'image/jpeg', 'size' => 1024],
            ], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
                'cid' => 'bafyreiabc123',
            ], 200);
        }

        return Http::response(str_repeat('x', 1024), 200); // media download
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        return data_get($request->data(), 'record.embed.images.0.alt') === '';
    });
});

test('bluesky publisher refreshes token when expired', function (): void {
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);

    Http::fake([
        'https://bsky.social/xrpc/com.atproto.server.refreshSession' => Http::response([
            'did' => 'did:plc:testuser123',
            'handle' => 'testuser.bsky.social',
            'accessJwt' => 'new-access-token',
            'refreshJwt' => 'new-refresh-token',
        ], 200),
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'refreshSession');
    });

    $this->socialAccount->refresh();
    expect($this->socialAccount->access_token)->toBe('new-access-token');
});

test('bluesky publisher throws exception on api error', function (): void {
    Http::fake([
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'error' => 'InvalidRequest',
            'message' => 'Something went wrong',
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class);
});

test('bluesky publisher throws token expired exception on auth error', function (): void {
    Http::fake([
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'error' => 'ExpiredToken',
            'message' => 'Token has expired',
        ], 401),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class);
});

test('bluesky publisher optimizes images before upload', function (): void {
    $tempFile = tempnam(sys_get_temp_dir(), 'bsky_test_');
    file_put_contents($tempFile, str_repeat('x', 1024));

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

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->once()
        ->with(Mockery::any(), Platform::Bluesky)
        ->andReturn($tempFile);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'uploadBlob')) {
            return Http::response([
                'blob' => [
                    '$type' => 'blob',
                    'ref' => ['$link' => 'bafkreiabc123'],
                    'mimeType' => 'image/jpeg',
                    'size' => 1024,
                ],
            ], 200);
        }

        if (str_contains($url, 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
                'cid' => 'bafyreiabc123',
            ], 200);
        }

        // Media download fallback (covers relative storage URLs in test env)
        return Http::response(str_repeat('x', 1024), 200);
    });

    $this->publisher->publish($this->post);

    @unlink($tempFile);
});

test('a dropped bluesky media download removes its temp file and waits for the publish retry ladder', function (): void {
    $this->post->update([
        'media' => [
            ['id' => 'test-media-id', 'path' => 'media/2026-01/test-image.jpg', 'url' => 'https://example.com/media/2026-01/test-image.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'test.jpg'],
        ],
    ]);
    $tempFile = null;

    Http::fake(function (Request $request, array $options) use (&$tempFile) {
        if (Str::contains($request->url(), 'example.com')) {
            $tempFile = $options['sink'];

            return Http::failedConnection('cURL error 18: transfer closed with 33104435 bytes remaining to read');
        }

        return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3textonly', 'cid' => 'bafyreiabc123'], 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(PlatformUnavailableException::class, 'Media download dropped');

    expect($tempFile)->not->toBeNull();
    $this->assertFileDoesNotExist($tempFile);
    Http::assertNotSent(fn (Request $request): bool => Str::contains($request->url(), 'createRecord'));
});

test('bluesky publisher stops publication when an image download fails', function (): void {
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

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3textonly',
                'cid' => 'bafyreiabc123',
            ], 200);
        }

        // CDN download returns 404 — blob upload is skipped
        return Http::response('Not Found', 404);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
});

test('bluesky publisher limits images to 4', function (): void {
    $mediaItems = [];
    for ($i = 0; $i < 6; $i++) {
        $mediaItems[] = [
            'id' => "test-media-{$i}",
            'path' => "media/2026-01/test-image-{$i}.jpg",
            'url' => "https://example.com/media/2026-01/test-image-{$i}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "test-{$i}.jpg",
        ];
    }
    $this->post->update(['media' => $mediaItems]);

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_test_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response([
                'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafkreiabc123'], 'mimeType' => 'image/jpeg', 'size' => 1024],
            ], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
                'cid' => 'bafyreiabc123',
            ], 200);
        }

        return Http::response(str_repeat('x', 1024), 200); // media download
    });

    $this->publisher->publish($this->post);

    // Six images provided, but Bluesky caps at 4: only 4 blobs upload and the embed carries 4.
    $uploads = Http::recorded(fn ($request) => str_contains($request->url(), 'uploadBlob'))->count();
    expect($uploads)->toBe(4);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'createRecord')
            && count($request['record']['embed']['images'] ?? []) === 4;
    });
});

test('bluesky publisher never publishes a partial image set', function (string $failure): void {
    $this->post->update(['media' => collect(['first', 'second'])->map(fn (string $id): array => [
        'id' => $id,
        'path' => "media/{$id}.gif",
        'url' => "https://example.com/{$id}.gif",
        'mime_type' => 'image/gif',
        'original_filename' => "{$id}.gif",
    ])->all()]);

    $uploads = 0;
    Http::fake(function ($request) use (&$uploads, $failure) {
        if (str_contains($request->url(), 'uploadBlob')) {
            $uploads++;

            if ($uploads === 2) {
                return match ($failure) {
                    'refusal' => Http::response(['error' => 'BlobTooLarge'], 413),
                    'server error' => Http::response(['error' => 'InternalServerError'], 500),
                    'connection' => Http::failedConnection(),
                    'missing blob' => Http::response([]),
                };
            }

            return Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'first-blob'], 'mimeType' => 'image/gif', 'size' => 1024]]);
        }

        return Http::response(str_repeat('x', 1024));
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    expect($uploads)->toBe(2);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
})->with(['refusal', 'server error', 'connection', 'missing blob']);

/**
 * Attach a single video to the post under test (mp4 by default).
 */
function attachBlueskyVideo(Post $post, string $mimeType = 'video/mp4', array $meta = []): void
{
    $post->update([
        'media' => [[
            'id' => 'test-video-id',
            'path' => 'media/2026-01/test-video.mp4',
            'url' => 'https://example.com/media/2026-01/test-video.mp4',
            'mime_type' => $mimeType,
            'original_filename' => 'test.mp4',
            'meta' => $meta,
        ]],
    ]);
}

/**
 * Fake the Bluesky video pipeline. Order matters: getServiceAuth must be
 * matched before uploadBlob because its query carries lxm=...uploadBlob.
 */
function fakeBlueskyVideoPipeline(string $jobState = 'JOB_STATE_COMPLETED', bool $blobOnComplete = true): void
{
    // Poll without sleeping so multi-poll paths stay instant under test.
    config(['trypost.platforms.bluesky.video_poll_seconds' => 0]);

    Http::fake(function ($request) use ($jobState, $blobOnComplete) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response([
                'service' => [[
                    'id' => '#atproto_pds',
                    'type' => 'AtprotoPersonalDataServer',
                    'serviceEndpoint' => 'https://pds.example.host',
                ]],
            ], 200);
        }

        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }

        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            // uploadVideo returns the jobStatus object directly (not wrapped).
            return Http::response(['jobId' => 'job-123', 'did' => 'did:plc:testuser123', 'state' => 'JOB_STATE_CREATED'], 200);
        }

        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            $status = ['jobId' => 'job-123', 'state' => $jobState];
            if ($jobState === 'JOB_STATE_COMPLETED' && $blobOnComplete) {
                $status['blob'] = ['$type' => 'blob', 'ref' => ['$link' => 'bafvideo123'], 'mimeType' => 'video/mp4', 'size' => 2048];
            }
            if ($jobState === 'JOB_STATE_FAILED') {
                $status['message'] = 'processing error';
            }

            return Http::response(['jobStatus' => $status], 200);
        }

        if (str_contains($url, 'createRecord')) {
            return Http::response([
                'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3vid123xyz',
                'cid' => 'bafyreivid123',
            ], 200);
        }

        return Http::response(str_repeat('v', 2048), 200); // video download
    });
}

test('bluesky publisher sends the video alt text, capped to the network limit, in the embed', function (): void {
    $longAlt = str_repeat('a', 2100);
    attachBlueskyVideo($this->post, meta: ['alt_text' => $longAlt]);

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        return data_get($request->data(), 'record.embed.$type') === 'app.bsky.embed.video'
            && data_get($request->data(), 'record.embed.alt') === str_repeat('a', Platform::Bluesky->altTextMaxLength());
    });
});

test('bluesky publisher uploads a video and embeds it', function (): void {
    attachBlueskyVideo($this->post);

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.video'
            && data_get($embed, 'video.ref.$link') === 'bafvideo123'
            && ! array_key_exists('alt', $embed);
    });

    // The video goes to the video service, never to the PDS uploadBlob endpoint.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'app.bsky.video.uploadVideo'));
});

test('bluesky publisher scopes the upload service-auth to the resolved PDS host', function (): void {
    attachBlueskyVideo($this->post);

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    // Audience for the upload token must be the real PDS host from the DID doc,
    // not the bsky.social entryway the account was connected through.
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'getServiceAuth')
            && str_contains($request->url(), 'aud=did%3Aweb%3Apds.example.host')
            && str_contains($request->url(), 'lxm=com.atproto.repo.uploadBlob');
    });
});

test('bluesky publisher stops after one upload when the account email is unconfirmed', function (): void {
    attachBlueskyVideo($this->post);

    $body = ['jobStatus' => ['did' => '', 'error' => 'unconfirmed_email', 'jobId' => '', 'state' => '']];

    Http::fake([
        'https://example.com/media/*' => Http::response(str_repeat('v', 2048)),
        'https://plc.directory/*' => Http::response(['service' => []]),
        'https://bsky.social/xrpc/com.atproto.server.getServiceAuth*' => Http::response(['token' => 'service-auth-token']),
        'https://video.bsky.app/xrpc/app.bsky.video.uploadVideo*' => Http::response($body, 401),
    ]);

    try {
        $this->publisher->publish($this->post);
        $this->fail('The unconfirmed email must stop publication.');
    } catch (BlueskyPublishException $exception) {
        expect($exception->category)->toBe(ErrorCategory::Permission)
            ->and($exception->platformErrorCode)->toBe('unconfirmed_email')
            ->and(json_decode($exception->rawResponse, true))->toBe($body)
            ->and($exception->userMessage)->toBe('Confirm your email in Bluesky settings, then try publishing again.')
            ->and($exception->isNetworkRejection())->toBeTrue();
    }

    expect(Http::recorded(fn ($request) => str_contains($request->url(), '/app.bsky.video.uploadVideo')))->toHaveCount(1);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/app.bsky.video.getJobStatus') || str_contains($request->url(), 'createRecord'));
});

test('bluesky publisher preserves video upload retries for other service failures', function (array|string $body, int $status): void {
    attachBlueskyVideo($this->post);

    Http::fake([
        'https://example.com/media/*' => Http::response(str_repeat('v', 2048)),
        'https://plc.directory/*' => Http::response(['service' => []]),
        'https://bsky.social/xrpc/com.atproto.server.getServiceAuth*' => Http::response(['token' => 'service-auth-token']),
        'https://video.bsky.app/xrpc/app.bsky.video.uploadVideo*' => Http::sequence()
            ->push($body, $status)
            ->push(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafretry'], 'mimeType' => 'video/mp4', 'size' => 2048]]),
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3retry',
            'cid' => 'bafpost',
        ]),
    ]);

    expect($this->publisher->publish($this->post)['id'])->toBe('3retry');
    expect(Http::recorded(fn ($request) => str_contains($request->url(), '/app.bsky.video.uploadVideo')))->toHaveCount(2);
})->with([
    'service token expired' => [['error' => 'ExpiredToken'], 401],
    'service token invalid' => [['error' => 'InvalidToken'], 401],
    'unexpected error shape' => [['error' => ['message' => 'Unavailable']], 503],
    'non-json response' => ['Service unavailable', 503],
    'email error with a server failure' => [['jobStatus' => ['error' => 'unconfirmed_email']], 503],
]);

test('bluesky publisher stops publication when video processing fails', function (): void {
    $this->post->update([
        'media' => [[
            'id' => 'test-video-id',
            'path' => 'media/2026-01/test-video.mp4',
            'url' => 'https://example.com/media/2026-01/test-video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'test.mp4',
        ]],
    ]);

    fakeBlueskyVideoPipeline('JOB_STATE_FAILED');

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
});

test('bluesky publisher retries a transient video transcode failure', function (): void {
    attachBlueskyVideo($this->post);
    config(['trypost.platforms.bluesky.video_poll_seconds' => 0]);

    $jobCalls = 0;
    Http::fake(function ($request) use (&$jobCalls) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [[
                'id' => '#atproto_pds',
                'type' => 'AtprotoPersonalDataServer',
                'serviceEndpoint' => 'https://pds.example.host',
            ]]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-123', 'state' => 'JOB_STATE_CREATED'], 200);
        }
        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            $jobCalls++;
            // First attempt's job fails transiently; the retry succeeds.
            if ($jobCalls === 1) {
                return Http::response(['jobStatus' => ['jobId' => 'job-123', 'state' => 'JOB_STATE_FAILED', 'message' => 'transient']], 200);
            }

            return Http::response(['jobStatus' => [
                'jobId' => 'job-123', 'state' => 'JOB_STATE_COMPLETED',
                'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafretry456'], 'mimeType' => 'video/mp4', 'size' => 2048],
            ]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3retry', 'cid' => 'bafretry'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    $this->publisher->publish($this->post);

    expect($jobCalls)->toBeGreaterThanOrEqual(2);
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }
        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.video'
            && data_get($embed, 'video.ref.$link') === 'bafretry456';
    });
});

test('bluesky publisher stops publication for an oversized video', function (): void {
    attachBlueskyVideo($this->post);
    config(['trypost.platforms.bluesky.video_max_bytes' => 1024]);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3big', 'cid' => 'bafbig'], 200);
        }

        // Video download is 2 KB — over the 1 KB cap set above.
        return Http::response(str_repeat('v', 2048), 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'app.bsky.video.uploadVideo'));
});

test('bluesky publisher stops publication when the video download fails', function (): void {
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3dl', 'cid' => 'bafdl'], 200);
        }

        return Http::response('Not Found', 404);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'getServiceAuth'));
});

test('bluesky publisher stops publication when service-auth minting fails', function (): void {
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['error' => 'AuthRequired'], 400);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3auth', 'cid' => 'bafauth'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'app.bsky.video.uploadVideo'));
});

test('bluesky publisher embeds the existing blob when upload returns 409 already-exists', function (): void {
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            // Re-upload of identical bytes: 409 carrying the already-finished job.
            return Http::response([
                'jobId' => 'job-dup', 'state' => 'JOB_STATE_COMPLETED',
                'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafdup789'], 'mimeType' => 'video/mp4', 'size' => 2048],
            ], 409);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3dup', 'cid' => 'bafdup'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }
        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.video'
            && data_get($embed, 'video.ref.$link') === 'bafdup789';
    });

    // The blob came straight from the 409 body; no job polling needed. Match the
    // endpoint path, not the bare NSID — the status-token getServiceAuth request
    // also carries `lxm=app.bsky.video.getJobStatus` in its query string.
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'xrpc/app.bsky.video.getJobStatus'));
});

test('bluesky publisher stops publication when upload returns no job id', function (): void {
    attachBlueskyVideo($this->post);
    config(['trypost.platforms.bluesky.video_poll_seconds' => 0]);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response([], 200); // neither blob nor jobId
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3nojob', 'cid' => 'bafnojob'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
});

test('bluesky publisher stops publication when getJobStatus errors', function (): void {
    attachBlueskyVideo($this->post);
    config(['trypost.platforms.bluesky.video_poll_seconds' => 0]);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-err', 'state' => 'JOB_STATE_CREATED'], 200);
        }
        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            return Http::response(['error' => 'InternalServerError'], 500);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3joberr', 'cid' => 'bafjoberr'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    // A failing getJobStatus bails immediately rather than sleeping to timeout.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'xrpc/app.bsky.video.getJobStatus'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
});

test('bluesky publisher backs off while video processing remains pending', function (): void {
    attachBlueskyVideo($this->post);
    config([
        'trypost.platforms.bluesky.video_poll_seconds' => 2,
        'trypost.platforms.bluesky.video_poll_max_seconds' => 30,
    ]);
    Sleep::fake();

    $statusChecks = 0;
    Http::fake(function ($request) use (&$statusChecks) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]]);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token']);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-backoff', 'state' => 'JOB_STATE_CREATED']);
        }
        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            $statusChecks++;

            if ($statusChecks === 8) {
                return Http::response(['jobStatus' => [
                    'jobId' => 'job-backoff',
                    'state' => 'JOB_STATE_COMPLETED',
                    'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafbackoff'], 'mimeType' => 'video/mp4', 'size' => 2048],
                ]]);
            }

            return Http::response(['jobStatus' => ['jobId' => 'job-backoff', 'state' => 'JOB_STATE_RUNNING']]);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3backoff', 'cid' => 'bafbackoff']);
        }

        return Http::response(str_repeat('v', 2048));
    });

    $this->publisher->publish($this->post);

    Sleep::assertSequence([
        Sleep::for(2)->seconds(),
        Sleep::for(2)->seconds(),
        Sleep::for(2)->seconds(),
        Sleep::for(4)->seconds(),
        Sleep::for(4)->seconds(),
        Sleep::for(4)->seconds(),
        Sleep::for(8)->seconds(),
    ]);
});

test('bluesky publisher caps video poll backoff at the configured maximum', function (): void {
    attachBlueskyVideo($this->post);
    config([
        'trypost.platforms.bluesky.video_poll_seconds' => 10,
        'trypost.platforms.bluesky.video_poll_max_seconds' => 30,
    ]);
    Sleep::fake();

    $statusChecks = 0;
    Http::fake(function ($request) use (&$statusChecks) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]]);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token']);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-cap', 'state' => 'JOB_STATE_CREATED']);
        }
        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            $statusChecks++;

            if ($statusChecks === 8) {
                return Http::response(['jobStatus' => [
                    'jobId' => 'job-cap',
                    'state' => 'JOB_STATE_COMPLETED',
                    'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafcap'], 'mimeType' => 'video/mp4', 'size' => 2048],
                ]]);
            }

            return Http::response(['jobStatus' => ['jobId' => 'job-cap', 'state' => 'JOB_STATE_RUNNING']]);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3cap', 'cid' => 'bafcap']);
        }

        return Http::response(str_repeat('v', 2048));
    });

    $this->publisher->publish($this->post);

    Sleep::assertSequence([
        Sleep::for(10)->seconds(),
        Sleep::for(10)->seconds(),
        Sleep::for(10)->seconds(),
        Sleep::for(20)->seconds(),
        Sleep::for(20)->seconds(),
        Sleep::for(20)->seconds(),
        Sleep::for(30)->seconds(),
    ]);
});

test('bluesky publisher retries the upload up to three times before giving up', function (): void {
    attachBlueskyVideo($this->post);
    config(['trypost.platforms.bluesky.video_poll_seconds' => 0]);

    $uploads = 0;
    Http::fake(function ($request) use (&$uploads) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            $uploads++;

            return Http::response(['jobId' => "job-{$uploads}", 'state' => 'JOB_STATE_CREATED'], 200);
        }
        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            return Http::response(['jobStatus' => ['jobId' => 'job', 'state' => 'JOB_STATE_FAILED', 'message' => 'permanent']], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3exhaust', 'cid' => 'bafex'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    expect($uploads)->toBe(3);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
});

test('bluesky publisher times out and stops publication when the job never completes', function (): void {
    attachBlueskyVideo($this->post);
    config(['trypost.platforms.bluesky.video_poll_seconds' => 0]);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-stuck', 'state' => 'JOB_STATE_CREATED'], 200);
        }
        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            // Never reaches a terminal state — exercises the poll timeout.
            return Http::response(['jobStatus' => ['jobId' => 'job-stuck', 'state' => 'JOB_STATE_RUNNING']], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3stuck', 'cid' => 'bafstuck'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
});

test('bluesky publisher falls back to the entryway when the DID document is unavailable', function (): void {
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['error' => 'NotFound'], 500); // DID doc unavailable
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-fb', 'state' => 'JOB_STATE_COMPLETED', 'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'baffb'], 'mimeType' => 'video/mp4', 'size' => 2048]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3fb', 'cid' => 'baffb'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    $this->publisher->publish($this->post);

    // With no DID doc, the upload-token audience falls back to the entryway host (bsky.social).
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'getServiceAuth')
            && str_contains($request->url(), 'aud=did%3Aweb%3Absky.social')
            && str_contains($request->url(), 'lxm=com.atproto.repo.uploadBlob');
    });
});

test('bluesky publisher resolves the PDS from a did:web document', function (): void {
    $this->socialAccount->update(['platform_user_id' => 'did:web:example.com']);
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'example.com/.well-known/did.json')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-web', 'state' => 'JOB_STATE_COMPLETED', 'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafweb'], 'mimeType' => 'video/mp4', 'size' => 2048]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:web:example.com/app.bsky.feed.post/3web', 'cid' => 'bafweb'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'example.com/.well-known/did.json'));
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'getServiceAuth')
            && str_contains($request->url(), 'aud=did%3Aweb%3Apds.example.host')
            && str_contains($request->url(), 'lxm=com.atproto.repo.uploadBlob');
    });
});

test('bluesky publisher builds the did:web document url from colon path segments', function (): void {
    $this->socialAccount->update(['platform_user_id' => 'did:web:example.com:user:alice']);
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'example.com/user/alice/did.json')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-seg', 'state' => 'JOB_STATE_COMPLETED', 'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafseg'], 'mimeType' => 'video/mp4', 'size' => 2048]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://x/app.bsky.feed.post/3seg', 'cid' => 'bafseg'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    $this->publisher->publish($this->post);

    // did:web:example.com:user:alice → https://example.com/user/alice/did.json
    Http::assertSent(fn ($request) => str_contains($request->url(), 'example.com/user/alice/did.json'));
});

test('bluesky publisher scopes the status service-auth to the video service', function (): void {
    attachBlueskyVideo($this->post);

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    // The getJobStatus token is minted for the video service DID, not the PDS.
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'getServiceAuth')
            && str_contains($request->url(), 'aud=did%3Aweb%3Avideo.bsky.app')
            && str_contains($request->url(), 'lxm=app.bsky.video.getJobStatus');
    });
});

test('bluesky publisher picks the PDS entry even when other services come first', function (): void {
    attachBlueskyVideo($this->post);
    config(['trypost.platforms.bluesky.video_poll_seconds' => 0]);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            // A labeler service is listed before the PDS; resolution must skip it.
            return Http::response(['service' => [
                ['id' => '#atproto_labeler', 'type' => 'AtprotoLabeler', 'serviceEndpoint' => 'https://labeler.example'],
                ['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://real-pds.example.host'],
            ]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            return Http::response(['jobId' => 'job-pds', 'state' => 'JOB_STATE_COMPLETED', 'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafpds'], 'mimeType' => 'video/mp4', 'size' => 2048]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3pds', 'cid' => 'bafpds'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    $this->publisher->publish($this->post);

    // The upload-token audience is the PDS host, not the labeler listed first.
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'getServiceAuth')
            && str_contains($request->url(), 'aud=did%3Aweb%3Areal-pds.example.host')
            && str_contains($request->url(), 'lxm=com.atproto.repo.uploadBlob');
    });
});

test('bluesky publisher uploads a webm video with the correct content type', function (): void {
    attachBlueskyVideo($this->post, 'video/webm');

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    // Bluesky accepts webm natively; send it as webm, not mislabeled mp4.
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'xrpc/app.bsky.video.uploadVideo')
            && str_contains($request->url(), '.webm')
            && $request->hasHeader('Content-Type', 'video/webm');
    });
});

test('bluesky publisher uploads a mov video with the quicktime content type', function (): void {
    attachBlueskyVideo($this->post, 'video/quicktime');

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'xrpc/app.bsky.video.uploadVideo')
            && str_contains($request->url(), '.mov')
            && $request->hasHeader('Content-Type', 'video/quicktime');
    });
});

test('bluesky publisher sends an unsupported video format as mp4', function (): void {
    attachBlueskyVideo($this->post, 'video/x-matroska'); // .mkv is not one of Bluesky's four formats

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    // Unknown formats fall back to mp4 and let the transcoder decide.
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'xrpc/app.bsky.video.uploadVideo')
            && str_contains($request->url(), '.mp4')
            && $request->hasHeader('Content-Type', 'video/mp4');
    });
});

test('bluesky publisher polls when a 409 carries an in-flight job without a blob', function (): void {
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            return Http::response(['token' => 'service-auth-token'], 200);
        }
        if (str_contains($url, 'app.bsky.video.uploadVideo')) {
            // 409 already-exists, but the job is still processing (no blob yet) — must poll.
            return Http::response(['jobId' => 'job-409', 'state' => 'JOB_STATE_CREATED'], 409);
        }
        if (str_contains($url, 'app.bsky.video.getJobStatus')) {
            return Http::response(['jobStatus' => ['jobId' => 'job-409', 'state' => 'JOB_STATE_COMPLETED', 'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'baf409poll'], 'mimeType' => 'video/mp4', 'size' => 2048]]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3p409', 'cid' => 'bafp409'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    $this->publisher->publish($this->post);

    // The 409 had no blob, so the job is polled and the completed blob is embedded.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'xrpc/app.bsky.video.getJobStatus'));
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }
        $embed = $request['record']['embed'] ?? null;

        return $embed && $embed['$type'] === 'app.bsky.embed.video'
            && data_get($embed, 'video.ref.$link') === 'baf409poll';
    });
});

test('bluesky publisher embeds images and skips the video when a post carries both', function (): void {
    $this->post->update([
        'media' => [
            ['id' => 'img', 'path' => 'media/2026-01/test.jpg', 'url' => 'https://example.com/test.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'test.jpg'],
            ['id' => 'vid', 'path' => 'media/2026-01/test.mp4', 'url' => 'https://example.com/test.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'test.mp4'],
        ],
    ]);

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_test_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'uploadBlob')) {
            return Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafimg'], 'mimeType' => 'image/jpeg', 'size' => 1024]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3both', 'cid' => 'bafboth'], 200);
        }

        return Http::response(str_repeat('x', 1024), 200);
    });

    $this->publisher->publish($this->post);

    // Images win; the embed is images and the video service is never touched.
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        return ($request['record']['embed']['$type'] ?? null) === 'app.bsky.embed.images';
    });
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'xrpc/app.bsky.video.uploadVideo'));
});

test('bluesky publisher stops publication when only the status token fails', function (): void {
    attachBlueskyVideo($this->post);

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'plc.directory')) {
            return Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.host']]], 200);
        }
        if (str_contains($url, 'getServiceAuth')) {
            // Upload token mints fine; only the getJobStatus token fails.
            return str_contains($url, 'lxm=app.bsky.video.getJobStatus')
                ? Http::response(['error' => 'AuthRequired'], 400)
                : Http::response(['token' => 'upload-token'], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3stok', 'cid' => 'bafstok'], 200);
        }

        return Http::response(str_repeat('v', 2048), 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(BlueskyPublishException::class, 'Media upload to Bluesky failed.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'xrpc/app.bsky.video.uploadVideo'));
});

test('bluesky publisher uploads an mpeg video with the correct content type', function (): void {
    attachBlueskyVideo($this->post, 'video/mpeg');

    fakeBlueskyVideoPipeline();

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'xrpc/app.bsky.video.uploadVideo')
            && str_contains($request->url(), '.mpeg')
            && $request->hasHeader('Content-Type', 'video/mpeg');
    });
});

test('bluesky publisher uploads a gif without optimizing it', function (): void {
    $this->post->update([
        'media' => [['id' => 'gif', 'path' => 'media/2026-01/test.gif', 'url' => 'https://example.com/test.gif', 'mime_type' => 'image/gif', 'original_filename' => 'test.gif']],
    ]);

    // GIFs are passed through untouched — the optimizer must not run.
    $this->mock(MediaOptimizer::class)->shouldReceive('optimizeImage')->never();

    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'uploadBlob')) {
            return Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafgif'], 'mimeType' => 'image/gif', 'size' => 1024]], 200);
        }
        if (str_contains($url, 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3gif', 'cid' => 'bafgif'], 200);
        }

        return Http::response(str_repeat('g', 1024), 200);
    });

    $this->publisher->publish($this->post);

    // The GIF is uploaded as-is with its original content type.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'uploadBlob')
        && $request->hasHeader('Content-Type', 'image/gif'));
});

test('bluesky publisher attaches an external card with a thumb for a bare link', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            // A public IP literal lets SafeHttpFetcher's SSRF guard pass without a real DNS lookup.
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_thumb_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafthumb'], 'mimeType' => 'image/jpeg', 'size' => 1024]], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz', 'cid' => 'bafyreiabc123'], 200);
        }

        return Http::response(str_repeat('x', 1024), 200); // og:image download
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.external'
            && $embed['external']['uri'] === 'https://example.com/article'
            && $embed['external']['title'] === 'The Article'
            && $embed['external']['description'] === 'A great read'
            && data_get($embed, 'external.thumb.ref.$link') === 'bafthumb';
    });
});

test('bluesky publisher attaches no external card when the user dropped the link preview', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);
    $this->post->update(['meta' => ['link_preview' => false]]);

    $this->mock(LinkCardFetcher::class)->shouldReceive('fetch')->never();

    Http::fake(fn ($request) => str_contains($request->url(), 'createRecord')
        ? Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz', 'cid' => 'bafyreiabc123'], 200)
        : Http::response([], 200));

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'createRecord')
        && ! isset($request['record']['embed']));
});

test('bluesky publisher builds an external card without a thumb when there is no image', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);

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
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.external'
            && ! isset($embed['external']['thumb']);
    });
});

test('bluesky publisher keeps the card when the thumb upload fails', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            // A public IP literal lets SafeHttpFetcher's SSRF guard pass without a real DNS lookup.
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_thumb_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response(['error' => 'InternalServerError'], 500);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz', 'cid' => 'bafyreiabc123'], 200);
        }

        return Http::response(str_repeat('x', 1024), 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.external'
            && ! isset($embed['external']['thumb']);
    });
});

test('bluesky publisher does not consult the link card fetcher when media is present', function (): void {
    $this->post->update([
        'content' => 'has media and a link https://example.com/article',
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $this->mock(LinkCardFetcher::class)->shouldReceive('fetch')->never();

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_img_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafimg'], 'mimeType' => 'image/jpeg', 'size' => 1024]], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz', 'cid' => 'bafyreiabc123'], 200);
        }

        return Http::response(str_repeat('x', 1024), 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'createRecord')
        && ($request['record']['embed']['$type'] ?? null) === 'app.bsky.embed.images');
});

test('bluesky publisher blocks the thumb download when the card image points at a private address', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'http://127.0.0.1/evil.jpg',
        ));

    Http::fake([
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.external'
            && ! isset($embed['external']['thumb']);
    });

    // The SSRF guard must block the download before any request to the private address fires.
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
});

test('bluesky publisher does not follow a redirect on the card thumb download', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            // The host guard passes (public IP literal); the redirect target does not.
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    Http::fake([
        'https://93.184.216.34/card.jpg' => Http::response('', 302, ['Location' => 'http://127.0.0.1/internal.jpg']),
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $embed = $request['record']['embed'] ?? null;

        return $embed
            && $embed['$type'] === 'app.bsky.embed.external'
            && ! isset($embed['external']['thumb']);
    });

    // The redirect to the internal address must never be followed.
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
});

test('bluesky publisher downloads the card thumb through the size-capped fetcher', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    $thumbOptions = null;
    Http::fake(function ($request, array $options) use (&$thumbOptions) {
        if (str_contains($request->url(), 'card.jpg')) {
            $thumbOptions = $options;

            return Http::response('', 500);
        }

        return Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz', 'cid' => 'bafyreiabc123'], 200);
    });

    $this->publisher->publish($this->post);

    expect(data_get($thumbOptions, 'allow_redirects'))->toBeFalse()
        ->and(data_get($thumbOptions, 'decode_content'))->toBeFalse()
        ->and(fn () => $thumbOptions['progress'](MediaType::Image->maxSizeInBytes() + 1, 0))->toThrow(RuntimeException::class);
});

test('bluesky publisher does not attach a card when a non-embeddable media item is attached', function (): void {
    $this->post->update([
        'content' => 'read this https://example.com/article',
        'media' => [[
            'id' => 'doc',
            'path' => 'media/2026-01/f.pdf',
            'url' => 'https://example.com/f.pdf',
            'mime_type' => 'application/pdf',
            'original_filename' => 'f.pdf',
        ]],
    ]);

    // A PDF is neither image nor video, so no embed is built for it; the card
    // gate must still short-circuit because media is attached to the post.
    $this->mock(LinkCardFetcher::class)->shouldReceive('fetch')->never();

    Http::fake([
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $record = $request['record'];

        return ! isset($record['embed'])
            && collect($record['facets'] ?? [])->contains(
                fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#link'
            );
    });
});

test('bluesky publisher publishes with only a facet when no card is available', function (): void {
    $this->post->update(['content' => 'read this https://example.com/article']);

    // beforeEach default mock returns null (no card).
    Http::fake([
        config('trypost.platforms.bluesky.default_service').'/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'createRecord')) {
            return false;
        }

        $record = $request['record'];

        return ! isset($record['embed'])
            && collect($record['facets'] ?? [])->contains(
                fn ($facet) => $facet['features'][0]['$type'] === 'app.bsky.richtext.facet#link'
            );
    });
});

test('bluesky publisher keeps links intact', function (): void {

    $this->post->update(['content' => 'New post: https://acme.com/blog']);

    Http::fake([
        'https://bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response([
            'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/3abc123xyz',
            'cid' => 'bafyreiabc123',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'createRecord')
        && $request['record']['text'] === 'New post: https://acme.com/blog');
});

test('a bluesky thread replies with root and parent strong refs', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Two', 'Three']]]);
    $service = data_get($this->socialAccount->meta, 'service');
    Http::fake(["{$service}/xrpc/com.atproto.repo.createRecord" => Http::sequence()
        ->push(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r1', 'cid' => 'c1'])
        ->push(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2'])
        ->push(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r3', 'cid' => 'c3'])]);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result)->toBe([
        'id' => 'r1',
        'url' => config('trypost.platforms.bluesky.web_app').'/profile/testuser.bsky.social/post/r1',
        'thread_reply_ids' => ['r2', 'r3'],
    ]);
    Http::assertSent(fn ($request): bool => data_get($request->data(), 'record.text') === 'Two'
        && data_get($request->data(), 'record.reply') === [
            'root' => ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r1', 'cid' => 'c1'],
            'parent' => ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r1', 'cid' => 'c1'],
        ]);
    Http::assertSent(fn ($request): bool => data_get($request->data(), 'record.text') === 'Three'
        && data_get($request->data(), 'record.$type') === 'app.bsky.feed.post'
        && data_get($request->data(), 'record.reply') === [
            'root' => ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r1', 'cid' => 'c1'],
            'parent' => ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2'],
        ]);
    Http::assertSentCount(3);
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'getPostThread'));
});

test('a bluesky thread embeds each reply media in that reply only', function (): void {
    $image = ['id' => 'reply-image', 'path' => 'media/2026-01/photo.jpg', 'url' => 'https://example.com/media/2026-01/photo.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'photo.jpg', 'meta' => ['alt_text' => 'A photo']];
    $this->post->update(['meta' => ['thread_replies' => [['text' => 'Two', 'media' => [$image]], 'Three']]]);

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'bsky_test_'), fn ($f) => file_put_contents($f, str_repeat('x', 1024))));

    $posts = ['r1', 'r2', 'r3'];
    Http::fake(function ($request) use (&$posts) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafkreiabc123'], 'mimeType' => 'image/jpeg', 'size' => 1024]], 200);
        }

        if (str_contains($request->url(), 'createRecord')) {
            $id = array_shift($posts);

            return Http::response(['uri' => "at://did:plc:testuser123/app.bsky.feed.post/{$id}", 'cid' => "c-{$id}"], 200);
        }

        return Http::response(str_repeat('x', 1024), 200);
    });

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['thread_reply_ids'])->toBe(['r2', 'r3']);
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'createRecord')
        && data_get($request->data(), 'record.text') === 'Two'
        && data_get($request->data(), 'record.embed.$type') === 'app.bsky.embed.images'
        && data_get($request->data(), 'record.embed.images.0.alt') === 'A photo'
        && data_get($request->data(), 'record.reply.parent.uri') === 'at://did:plc:testuser123/app.bsky.feed.post/r1');
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'createRecord')
        && data_get($request->data(), 'record.text') === 'Three'
        && data_get($request->data(), 'record.embed') === null);
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'createRecord')
        && data_get($request->data(), 'record.reply') === null
        && data_get($request->data(), 'record.embed.$type') === 'app.bsky.embed.images');
});

test('a bluesky thread resumes from the stored segments without posting the root again', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Two', 'Three']]]);
    $service = data_get($this->socialAccount->meta, 'service');
    $appView = config('trypost.platforms.bluesky.public_appview');
    Http::fake([
        "{$appView}/xrpc/app.bsky.feed.getPostThread*" => Http::response(['thread' => [
            '$type' => 'app.bsky.feed.defs#threadViewPost',
            'post' => ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2'],
            'replies' => [],
        ]]),
        "{$service}/xrpc/com.atproto.repo.createRecord" => Http::sequence()
            ->push(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r1', 'cid' => 'c1'])
            ->push(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2'])
            ->push(['error' => 'InvalidRequest', 'message' => 'Bad'], 400)
            ->push(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r3', 'cid' => 'c3']),
    ]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))->toThrow(BlueskyPublishException::class);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['id'])->toBe('r1')->and($result['thread_reply_ids'])->toBe(['r2', 'r3']);
    Http::assertSentCount(5);
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'getPostThread'));
    Http::assertSent(fn ($request): bool => data_get($request->data(), 'record.text') === 'Three'
        && data_get($request->data(), 'record.reply.parent') === ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2']);
});

test('a bluesky thread stops on reply media failure and resumes without repeating its root', function (): void {
    $image = [
        'id' => 'reply-image',
        'path' => 'media/reply.gif',
        'url' => 'https://example.com/reply.gif',
        'mime_type' => 'image/gif',
        'original_filename' => 'reply.gif',
    ];
    $this->post->update(['meta' => ['thread_replies' => [['text' => 'Two', 'media' => [$image]]]]]);

    $failUpload = true;
    $records = 0;
    Http::fake(function ($request) use (&$failUpload, &$records) {
        if (str_contains($request->url(), 'uploadBlob')) {
            return $failUpload
                ? Http::response(['error' => 'InternalServerError'], 500)
                : Http::response(['blob' => ['$type' => 'blob', 'ref' => ['$link' => 'reply-blob'], 'mimeType' => 'image/gif', 'size' => 1024]]);
        }

        if (str_contains($request->url(), 'getPostThread')) {
            return Http::response(['thread' => ['replies' => []]]);
        }

        if (str_contains($request->url(), 'createRecord')) {
            $records++;

            return Http::response(['uri' => "at://did:plc:testuser123/app.bsky.feed.post/r{$records}", 'cid' => "c{$records}"]);
        }

        return Http::response(str_repeat('x', 1024));
    });

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(BlueskyPublishException::class);

    expect($records)->toBe(1)
        ->and(data_get($this->post->fresh()->error_context, 'thread_progress.0.id'))->toBe('r1');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'createRecord')
        && data_get($request->data(), 'record.text') === 'Two');

    $failUpload = false;
    $result = $this->publisher->publish($this->post->fresh());

    expect($records)->toBe(2)
        ->and($result['id'])->toBe('r1')
        ->and($result['thread_reply_ids'])->toBe(['r2']);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'createRecord')
        && data_get($request->data(), 'record.text') === 'Two'
        && data_get($request->data(), 'record.embed.images.0.image.ref.$link') === 'reply-blob');
});

function blueskyThreadCheckpoint(Post $post): void
{
    ThreadProgress::remember($post, [
        ['hash' => 'root', 'id' => 'r1', 'url' => 'https://bsky.app/profile/testuser.bsky.social/post/r1', 'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r1', 'cid' => 'c1'],
        ['hash' => ThreadProgress::hash('Two'), 'id' => 'r2', 'url' => 'https://bsky.app/profile/testuser.bsky.social/post/r2', 'uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2'],
    ]);
}

function blueskyThreadReply(string $did, string $text, string $rkey): array
{
    return [
        '$type' => 'app.bsky.feed.defs#threadViewPost',
        'post' => [
            'uri' => "at://{$did}/app.bsky.feed.post/{$rkey}",
            'cid' => "cid-{$rkey}",
            'author' => ['did' => $did, 'handle' => 'someone.bsky.social'],
            'record' => ['$type' => 'app.bsky.feed.post', 'text' => $text],
        ],
    ];
}

test('a resumed bluesky thread adopts a reply already live instead of posting it again', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Two', 'Three']]]);
    blueskyThreadCheckpoint($this->post);
    $service = data_get($this->socialAccount->meta, 'service');
    $appView = config('trypost.platforms.bluesky.public_appview');
    Http::fake([
        "{$appView}/xrpc/app.bsky.feed.getPostThread*" => Http::response(['thread' => [
            '$type' => 'app.bsky.feed.defs#threadViewPost',
            'post' => ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2'],
            'replies' => [
                blueskyThreadReply('did:plc:stranger', 'Three', 'x9'),
                blueskyThreadReply('did:plc:testuser123', 'Three', 'r3'),
            ],
        ]]),
        "{$service}/xrpc/com.atproto.repo.createRecord" => Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/dup', 'cid' => 'dup']),
    ]);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['id'])->toBe('r1')->and($result['thread_reply_ids'])->toBe(['r2', 'r3']);
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'createRecord'));
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'getPostThread')
        && data_get($request->data(), 'uri') === 'at://did:plc:testuser123/app.bsky.feed.post/r2'
        && (string) data_get($request->data(), 'depth') === '1'
        && (string) data_get($request->data(), 'parentHeight') === '0');
});

test('a resumed bluesky thread posts the missing reply when none of ours is live', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Two', 'Three']]]);
    blueskyThreadCheckpoint($this->post);
    $service = data_get($this->socialAccount->meta, 'service');
    $appView = config('trypost.platforms.bluesky.public_appview');
    Http::fake([
        "{$appView}/xrpc/app.bsky.feed.getPostThread*" => Http::response(['thread' => [
            '$type' => 'app.bsky.feed.defs#threadViewPost',
            'post' => ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2'],
            'replies' => [
                blueskyThreadReply('did:plc:stranger', 'Three', 'x9'),
                blueskyThreadReply('did:plc:testuser123', 'Something else', 'x8'),
            ],
        ]]),
        "{$service}/xrpc/com.atproto.repo.createRecord" => Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r3', 'cid' => 'c3']),
    ]);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['thread_reply_ids'])->toBe(['r2', 'r3']);
    Http::assertSent(fn ($request): bool => data_get($request->data(), 'record.text') === 'Three'
        && data_get($request->data(), 'record.reply.parent') === ['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r2', 'cid' => 'c2']);
});

test('a resumed bluesky thread still posts when the thread lookup fails', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Two', 'Three']]]);
    blueskyThreadCheckpoint($this->post);
    $service = data_get($this->socialAccount->meta, 'service');
    $appView = config('trypost.platforms.bluesky.public_appview');
    Http::fake([
        "{$appView}/xrpc/app.bsky.feed.getPostThread*" => Http::response(['error' => 'NotFound'], 400),
        "{$service}/xrpc/com.atproto.repo.createRecord" => Http::response(['uri' => 'at://did:plc:testuser123/app.bsky.feed.post/r3', 'cid' => 'c3']),
    ]);

    expect($this->publisher->publish($this->post->fresh())['thread_reply_ids'])->toBe(['r2', 'r3']);
});
