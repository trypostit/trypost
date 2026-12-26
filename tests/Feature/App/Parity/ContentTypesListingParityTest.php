<?php

declare(strict_types=1);

use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Platform\ListContentTypesTool;
use App\Support\ChannelPermissions;

beforeEach(function (): void {
    ['user' => $this->user, 'workspace' => $this->workspace, 'token' => $this->token] = parityContext();
});

function contentTypesListingApi(object $test): array
{
    return $test->withHeaders(parityApi($test->token))->getJson(route('api.content-types'))->assertOk()->json('platforms');
}

function contentTypesListingPlatform(array $platforms, string $platform): array
{
    return collect($platforms)->firstWhere('platform', $platform);
}

function contentTypesListingType(array $platforms, string $platform, string $type): array
{
    return collect(contentTypesListingPlatform($platforms, $platform)['content_types'])->firstWhere('value', $type);
}

test('api and mcp list exactly the same platforms payload', function (): void {
    $mcp = null;

    TryPostServer::actingAs($this->user)->tool(ListContentTypesTool::class, [])
        ->assertOk()
        ->assertStructuredContent(function ($json) use (&$mcp): void {
            $mcp = $json->toArray()['platforms'];
            $json->etc();
        });

    expect($mcp)->toEqual(contentTypesListingApi($this));
});

test('content types say which ones publish no text', function (): void {
    $platforms = contentTypesListingApi($this);

    expect(contentTypesListingType($platforms, 'instagram', 'instagram_story')['captionless'])->toBeTrue()
        ->and(contentTypesListingType($platforms, 'instagram', 'instagram_feed')['captionless'])->toBeFalse();
});

test('content types say a document must be the only attachment', function (): void {
    $platforms = contentTypesListingApi($this);

    expect(contentTypesListingType($platforms, 'linkedin', 'linkedin_post')['document_must_be_alone'])->toBeTrue()
        ->and(contentTypesListingType($platforms, 'x', 'x_post')['document_must_be_alone'])->toBeFalse();
});

test('content types say where thread replies are supported and how many', function (): void {
    $platforms = contentTypesListingApi($this);

    expect(contentTypesListingType($platforms, 'x', 'x_post'))
        ->toMatchArray(['supports_thread_replies' => true, 'max_thread_replies' => 24])
        ->and(contentTypesListingType($platforms, 'bluesky', 'bluesky_post')['supports_thread_replies'])->toBeTrue()
        ->and(contentTypesListingType($platforms, 'instagram', 'instagram_story'))
        ->toMatchArray(['supports_thread_replies' => false, 'max_thread_replies' => null]);
});

test('instagram comment capability is listed per login variant and only for feed and reel', function (string $enabled, string $disabled): void {
    config([
        "trypost.platforms.{$enabled}.scopes" => ChannelPermissions::missingFrom([], Platform::from($enabled), GatedFeature::ThreadReplies),
        "trypost.platforms.{$disabled}.scopes" => [],
    ]);

    $platforms = contentTypesListingApi($this);
    $supported = ['supports_thread_replies' => true, 'max_thread_replies' => 1];
    $unsupported = ['supports_thread_replies' => false, 'max_thread_replies' => null];

    expect(contentTypesListingType($platforms, $enabled, 'instagram_feed'))->toMatchArray($supported)
        ->and(contentTypesListingType($platforms, $enabled, 'instagram_reel'))->toMatchArray($supported)
        ->and(contentTypesListingType($platforms, $enabled, 'instagram_story'))->toMatchArray($unsupported)
        ->and(contentTypesListingType($platforms, $disabled, 'instagram_feed'))->toMatchArray($unsupported)
        ->and(collect($platforms)->pluck('content_types')->flatten(1)->pluck('value'))->not->toContain('instagram_comment');

    TryPostServer::actingAs($this->user)->tool(ListContentTypesTool::class, [])
        ->assertOk()->assertStructuredContent(fn ($json) => $json->where('platforms', $platforms));
})->with([
    'instagram login enabled' => ['instagram', 'instagram-facebook'],
    'facebook login enabled' => ['instagram-facebook', 'instagram'],
]);

test('a linkedin post lists one thread reply and the comment type is never listed', function (): void {
    $platforms = contentTypesListingApi($this);

    expect(contentTypesListingType($platforms, 'linkedin', 'linkedin_post'))
        ->toMatchArray(['supports_thread_replies' => true, 'max_thread_replies' => 1])
        ->and(contentTypesListingType($platforms, 'linkedin-page', 'linkedin_page_post'))
        ->toMatchArray(['supports_thread_replies' => true, 'max_thread_replies' => 1])
        ->and(collect($platforms)->pluck('content_types')->flatten(1)->pluck('value'))->not->toContain('linkedin_comment');
});

test('platforms list the meta required to schedule or publish', function (): void {
    $platforms = contentTypesListingApi($this);

    expect(contentTypesListingPlatform($platforms, 'tiktok')['required_meta'])->toBe(['privacy_level'])
        ->and(contentTypesListingPlatform($platforms, 'pinterest')['required_meta'])->toBe(['board_id'])
        ->and(contentTypesListingPlatform($platforms, 'discord')['required_meta'])->toBe(['channel_id'])
        ->and(contentTypesListingPlatform($platforms, 'mastodon')['required_meta'])->toBe(['visibility'])
        ->and(contentTypesListingPlatform($platforms, 'linkedin')['required_meta'])->toBe([]);
});

test('platforms list hashtag, alt text and long post limits', function (): void {
    $platforms = contentTypesListingApi($this);

    expect(contentTypesListingPlatform($platforms, 'instagram'))
        ->toMatchArray(['max_hashtags' => 5])
        ->and(contentTypesListingPlatform($platforms, 'linkedin')['max_hashtags'])->toBeNull()
        ->and(contentTypesListingPlatform($platforms, 'x'))
        ->toMatchArray(['max_content_length' => 280, 'alt_text_max_length' => 1000])
        ->not->toHaveKey('long_post_content_length');
});
