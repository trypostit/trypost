<?php

declare(strict_types=1);

use App\Ai\Agents\PostContentShortener;
use App\Ai\Agents\PostWritingAssistant;
use App\Enums\Ai\PostAssistantMode;
use App\Enums\PostHog\AiEvent;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\Locale;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\ContentSanitizer;
use App\Support\AiPromptRules;
use App\Support\Social\XPoll;
use Illuminate\Auth\Access\Response as AuthResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Ai\Prompts\AgentPrompt;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

test('legacy creation and progress endpoints are retired', function (): void {
    expect(Route::has('app.posts.ai.create'))->toBeFalse();
    expect(Route::has('app.posts.ai.loading'))->toBeFalse();
    expect(Route::has('api.posts.ai.assist'))->toBeFalse();
    expect(Route::has('api.posts.ai.alt-text'))->toBeFalse();
    expect(Route::has('app.posts.ai.generate'))->toBeFalse();
    expect(Route::has('app.posts.ai.review'))->toBeFalse();
    expect(Route::has('app.posts.ai.regenerate-media'))->toBeFalse();
});

test('legacy AI creation link opens the assistant in the composer', function (): void {
    $this->actingAs($this->user)
        ->get(route('app.posts.create', ['ai' => 1, 'templates' => 1]))
        ->assertRedirect(route('app.posts.index'))
        ->assertSessionHas('flash.openPostComposer.assistant', true);

    $this->actingAs($this->user)
        ->get(route('app.posts.index', ['compose' => 1, 'assistant' => 1]))
        ->assertRedirect(route('app.posts.index'))
        ->assertSessionHas('flash.openPostComposer.assistant', true);
});

test('assistant requires authentication', function (): void {
    $this->postJson(route('app.posts.ai.assist'), [
        'mode' => 'generate',
        'prompt' => 'A post about our new product',
    ])->assertStatus(Response::HTTP_UNAUTHORIZED);
});

test('assistant rejects the retired write_more mode', function (): void {
    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), ['mode' => 'write_more', 'prompt' => 'A post about our new product'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['mode']);
});

test('assistant validates the prompt, content and platform', function (array $payload, string $field): void {
    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'generate without prompt' => [['mode' => 'generate'], 'prompt'],
    'rephrase without content' => [['mode' => 'rephrase'], 'current_content'],
    'unknown platform' => [['mode' => 'generate', 'prompt' => 'announce our summer launch today', 'platform' => 'myspace'], 'platform'],
    'unknown content type' => [['mode' => 'generate', 'prompt' => 'announce our summer launch today', 'content_type' => 'x_story'], 'content_type'],
    'prompt under four words' => [['mode' => 'generate', 'prompt' => 'make it pop'], 'prompt'],
    'prompt over the length limit' => [['mode' => 'generate', 'prompt' => str_repeat('word ', 2000).'x'], 'prompt'],
]);

test('a short prompt is told how many words it needs', function (): void {
    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), ['mode' => 'generate', 'prompt' => 'make it pop'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['prompt' => __('posts.composer.assistant_prompt_min_words', ['count' => AiPromptRules::PROMPT_MIN_WORDS])]);
});

test('assistant accepts prompts that meet the word and length rules', function (string $prompt): void {
    PostWritingAssistant::fake(['ok']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), ['mode' => 'generate', 'prompt' => $prompt])
        ->assertOk();
})->with([
    'japanese prompt' => ['新商品を紹介'],
    'prompt at the length limit' => [str_repeat('word ', 1999).'words'],
]);

test('web assistant suggests a caption without creating a post', function (): void {
    PostWritingAssistant::fake(['A fresh caption']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'Introduce our new product',
        ])
        ->assertOk()
        ->assertJsonPath('content', 'A fresh caption');

    PostWritingAssistant::assertPrompted('Introduce our new product');
    $this->assertDatabaseCount('posts', 0);
});

test('assistant instructions name the locale language and carry no brand context', function (): void {
    $instructions = (new PostWritingAssistant(PostAssistantMode::Rephrase, 'Hello world', Locale::German))->instructions();

    expect($instructions)
        ->toContain('German (de)')
        ->not->toContain('Brand');
});

test('assistant writes in the requesting user locale', function (): void {
    PostWritingAssistant::fake(['Olá mundo']);
    $this->user->update(['locale' => Locale::PortugueseBrazil]);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'rephrase',
            'current_content' => 'Hello world',
        ])
        ->assertOk();

    PostWritingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->locale === Locale::PortugueseBrazil
        && ! str_contains(strtolower($prompt->agent->instructions()), 'brand'));
});

test('a suggestion for X is shortened to fit what X counts', function (): void {
    config()->set('trypost.self_hosted', true);
    PostWritingAssistant::fake([str_repeat('Great news for everyone. ', 16)]);
    PostContentShortener::fake(['Great news, short and sweet.']);

    $content = $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
            'platform' => Platform::X->value,
        ])
        ->assertOk()
        ->json('content');

    expect($content)->toBe('Great news, short and sweet.')
        ->and(mb_strlen(app(ContentSanitizer::class)->displayText($content, Platform::X)))->toBeLessThanOrEqual(Platform::X->maxContentLength());

    PostContentShortener::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Great news for everyone.'));
});

test('the assistant writes for the account limit of the card it serves', function (array $meta, int $limit, bool $shortened): void {
    config()->set('trypost.self_hosted', true);
    $account = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'meta' => $meta]);
    $long = trim(str_repeat('Great news for everyone. ', 16));
    PostWritingAssistant::fake([$long]);
    PostContentShortener::fake(['Great news, short and sweet.']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
            'platform' => Platform::X->value,
            'social_account_id' => $account->id,
        ])
        ->assertOk()
        ->assertJsonPath('content', $shortened ? 'Great news, short and sweet.' : $long);

    PostWritingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), "Hard limit: {$limit} characters"));
})->with([
    'premium account' => [['x_subscription_type' => 'Premium'], 25000, false],
    'free account' => [[], 280, true],
]);

test('the assistant keeps the long post limit for a regular post on an account with long posts', function (): void {
    config()->set('trypost.self_hosted', true);
    $account = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'meta' => ['x_subscription_type' => 'Premium']]);
    PostWritingAssistant::fake(['Big news.']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
            'platform' => Platform::X->value,
            'social_account_id' => $account->id,
            'content_type' => ContentType::XPost->value,
        ])
        ->assertOk();

    PostWritingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => Str::contains($prompt->agent->instructions(), 'Hard limit: '.SocialAccount::X_LONG_POST_LENGTH.' characters'));
});

test('the assistant writes a poll question within 280 characters even on an account with long posts', function (): void {
    config()->set('trypost.self_hosted', true);
    $account = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'meta' => ['x_subscription_type' => 'Premium']]);
    PostWritingAssistant::fake(['Tabs or spaces?']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'ask our followers about tabs or spaces',
            'platform' => Platform::X->value,
            'social_account_id' => $account->id,
            'content_type' => ContentType::XPoll->value,
        ])
        ->assertOk();

    PostWritingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => Str::contains($prompt->agent->instructions(), 'Hard limit: '.XPoll::QUESTION_MAX_LENGTH.' characters'));
});

test('the assistant writes a mastodon or threads poll question within the account limit, not 280', function (string $platform, ContentType $type): void {
    config()->set('trypost.self_hosted', true);
    $account = SocialAccount::factory()->{$platform}()->create(['workspace_id' => $this->workspace->id]);
    PostWritingAssistant::fake(['Tabs or spaces?']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'ask our followers about tabs or spaces',
            'platform' => $account->platform->value,
            'social_account_id' => $account->id,
            'content_type' => $type->value,
        ])
        ->assertOk();

    expect($account->maxContentLength())->toBe(500);
    PostWritingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => Str::contains($prompt->agent->instructions(), "Hard limit: {$account->maxContentLength()} characters"));
})->with([
    'mastodon' => ['mastodon', ContentType::MastodonPoll],
    'threads' => ['threads', ContentType::ThreadsPoll],
]);

test('the assistant ignores a post type of another network when picking the limit', function (): void {
    PostWritingAssistant::fake(['Big news.']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
            'platform' => Platform::LinkedIn->value,
            'content_type' => ContentType::XPoll->value,
        ])
        ->assertOk();

    PostWritingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => Str::contains($prompt->agent->instructions(), 'Hard limit: '.Platform::LinkedIn->maxContentLength().' characters'));
});

test('the assistant rewrites a post as long as the longest post', function (): void {
    PostWritingAssistant::fake(['Shorter']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'shorten',
            'current_content' => str_repeat('a', 20000),
            'previous_content' => str_repeat('b', 20000),
        ])
        ->assertOk();
});

test('the assistant only accepts an account of the current workspace', function (): void {
    $foreign = SocialAccount::factory()->x()->create();

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
            'social_account_id' => $foreign->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['social_account_id']);
});

test('a suggestion without a platform is returned unchanged', function (): void {
    config()->set('trypost.self_hosted', true);
    $long = trim(str_repeat('Great news for everyone. ', 16));
    PostWritingAssistant::fake([$long]);
    PostContentShortener::fake(['unused']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
        ])
        ->assertOk()
        ->assertJsonPath('content', $long);

    PostContentShortener::assertNeverPrompted();
});

test('assistant denied by the AI gate never calls the model', function (): void {
    PostWritingAssistant::fake(['unused']);
    Gate::before(fn (User $user, string $ability): ?AuthResponse => $ability === 'useAi'
        ? AuthResponse::deny(__('billing.flash.subscription_required'))
        : null);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
        ])
        ->assertStatus(Response::HTTP_PAYMENT_REQUIRED)
        ->assertJsonPath('message', __('billing.flash.subscription_required'));

    PostWritingAssistant::assertNeverPrompted();
});

test('an unsubscribed account is stopped before the model is called', function (): void {
    config()->set('trypost.self_hosted', false);
    PostWritingAssistant::fake(['unused']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
        ])
        ->assertRedirect(route('app.welcome.plan'));

    PostWritingAssistant::assertNeverPrompted();
});

test('an empty model response is a validation error on the prompt', function (): void {
    PostWritingAssistant::fake(['   ']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'generate',
            'prompt' => 'announce our summer launch today',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['prompt']);
});

test('regenerate sends the previous suggestion to the agent', function (): void {
    PostWritingAssistant::fake(['A different take']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => 'regenerate',
            'prompt' => 'announce our summer launch today',
            'previous_content' => 'Old version',
        ])
        ->assertOk()
        ->assertJsonPath('content', 'A different take');

    PostWritingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->previousContent === 'Old version'
        && str_contains($prompt->agent->instructions(), 'Old version'));
});

test('assistant route keeps its rate limit', function (): void {
    expect(collect(Route::getRoutes()->getByName('app.posts.ai.assist')->gatherMiddleware()))
        ->toContain('throttle:10,1');
});

test('a failing provider is reported and returns a translated bad gateway', function (): void {
    Exceptions::fake();
    PostWritingAssistant::fake([fn () => throw new ConnectionException('timeout')]);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), ['mode' => PostAssistantMode::Generate->value, 'current_content' => '', 'prompt' => 'Write a short post please'])
        ->assertStatus(Response::HTTP_BAD_GATEWAY)
        ->assertJsonPath('message', __('posts.composer.assistant_error'));

    Exceptions::assertReported(ConnectionException::class);
});

test('ai assist tracks the mode', function (): void {
    enablePostHog();
    Queue::fake([CaptureAccountEvent::class]);
    PostWritingAssistant::fake(['A fresh caption']);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => PostAssistantMode::Generate->value,
            'prompt' => 'Introduce our new product',
        ])
        ->assertOk();

    Queue::assertPushedOn('posthog', CaptureAccountEvent::class, fn (CaptureAccountEvent $job) => $job->event === AiEvent::AssistUsed
        && $job->distinctId === (string) $this->user->id
        && $job->accountId === (string) $this->workspace->account_id
        && $job->properties === [
            'mode' => PostAssistantMode::Generate->value,
            'workspace_id' => (string) $this->workspace->id,
        ]);
});

test('a failed ai assist is not tracked', function (): void {
    enablePostHog();
    Queue::fake([CaptureAccountEvent::class]);
    PostWritingAssistant::fake([fn () => throw new ConnectionException('timeout')]);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => PostAssistantMode::Generate->value,
            'prompt' => 'Introduce our new product',
        ])
        ->assertStatus(Response::HTTP_BAD_GATEWAY);

    Queue::assertNotPushed(CaptureAccountEvent::class);
});

test('ai assist still returns the content when tracking it fails', function (): void {
    enablePostHog();
    PostWritingAssistant::fake(['A fresh caption']);
    failDispatchOf(CaptureAccountEvent::class);

    $this->actingAs($this->user)
        ->postJson(route('app.posts.ai.assist'), [
            'mode' => PostAssistantMode::Generate->value,
            'prompt' => 'Introduce our new product',
        ])
        ->assertOk()
        ->assertJsonPath('content', 'A fresh caption');
});
