<?php

declare(strict_types=1);

use App\Enums\Analytics\ExportFormat;
use App\Features\Inbox;
use App\Http\Controllers\App\ApiKeyController;
use App\Http\Controllers\App\BillingController;
use App\Http\Controllers\App\BillingInvoiceController;
use App\Http\Controllers\App\CanvaController;
use App\Http\Controllers\App\ChangelogEntryReactionController;
use App\Http\Controllers\App\ChangelogEntryViewController;
use App\Http\Controllers\App\ChannelChargeController;
use App\Http\Controllers\App\ChannelConnectCheckController;
use App\Http\Controllers\App\ChannelController;
use App\Http\Controllers\App\ChannelInboxController;
use App\Http\Controllers\App\ChannelInboxListController;
use App\Http\Controllers\App\ChannelPlanController;
use App\Http\Controllers\App\ChannelPostingScheduleController;
use App\Http\Controllers\App\ChannelQueueController;
use App\Http\Controllers\App\ChannelReviewController;
use App\Http\Controllers\App\ChannelXAnalyticsController;
use App\Http\Controllers\App\ChannelXInboxController;
use App\Http\Controllers\App\ComposerAccountDataController;
use App\Http\Controllers\App\ComposerLiveDataController;
use App\Http\Controllers\App\DiscordController as AppDiscordController;
use App\Http\Controllers\App\FaviconController;
use App\Http\Controllers\App\GiphyController;
use App\Http\Controllers\App\GoogleMediaController;
use App\Http\Controllers\App\GooglePhotosSessionController;
use App\Http\Controllers\App\IdeaController;
use App\Http\Controllers\App\IdeaGenerateController;
use App\Http\Controllers\App\IdeaStageController;
use App\Http\Controllers\App\InboxCannedResponseController;
use App\Http\Controllers\App\InboxChannelSyncController;
use App\Http\Controllers\App\InboxConversationController;
use App\Http\Controllers\App\InboxConversationMessageController;
use App\Http\Controllers\App\InboxListController;
use App\Http\Controllers\App\InboxMessageController;
use App\Http\Controllers\App\InboxReplyController;
use App\Http\Controllers\App\InboxResolutionController;
use App\Http\Controllers\App\InsightsController;
use App\Http\Controllers\App\InstagramAudioController;
use App\Http\Controllers\App\IntegrationController;
use App\Http\Controllers\App\LibraryTemplateController;
use App\Http\Controllers\App\LinkPreviewController;
use App\Http\Controllers\App\LinkPreviewMediaController;
use App\Http\Controllers\App\McpPromptController;
use App\Http\Controllers\App\McpSettingsController;
use App\Http\Controllers\App\MediaAltTextController;
use App\Http\Controllers\App\MediaFileController;
use App\Http\Controllers\App\MediaImportController;
use App\Http\Controllers\App\MediaUploadController;
use App\Http\Controllers\App\PinterestBoardController;
use App\Http\Controllers\App\PostAiAssistantController;
use App\Http\Controllers\App\PostApprovalController;
use App\Http\Controllers\App\PostController;
use App\Http\Controllers\App\PostGroupController;
use App\Http\Controllers\App\PostLabelController;
use App\Http\Controllers\App\PostNoteController;
use App\Http\Controllers\App\PostNoteMentionableController;
use App\Http\Controllers\App\PostNoteReactionController;
use App\Http\Controllers\App\PostRecurrenceController;
use App\Http\Controllers\App\PostRetryController;
use App\Http\Controllers\App\PostScheduleController;
use App\Http\Controllers\App\PostTemplateController;
use App\Http\Controllers\App\PostTemplatePickerController;
use App\Http\Controllers\App\ReferralSourceController;
use App\Http\Controllers\App\RepurposeController;
use App\Http\Controllers\App\RssFeedCollectionController;
use App\Http\Controllers\App\RssFeedController;
use App\Http\Controllers\App\RssFeedItemController;
use App\Http\Controllers\App\Settings\ConnectedAccountController;
use App\Http\Controllers\App\Settings\NotificationPreferenceController;
use App\Http\Controllers\App\Settings\PasswordController;
use App\Http\Controllers\App\Settings\PreferencesController;
use App\Http\Controllers\App\Settings\ProfileController;
use App\Http\Controllers\App\Settings\SessionController;
use App\Http\Controllers\App\TourController;
use App\Http\Controllers\App\UnsplashController;
use App\Http\Controllers\App\WalletAutoTopUpController;
use App\Http\Controllers\App\WalletTopUpController;
use App\Http\Controllers\App\WebdavMediaController;
use App\Http\Controllers\App\WebhookController;
use App\Http\Controllers\App\WelcomeController;
use App\Http\Controllers\App\WorkspaceController;
use App\Http\Controllers\App\WorkspaceInviteController;
use App\Http\Controllers\App\WorkspaceLabelController;
use App\Http\Controllers\App\WorkspaceSignatureController;
use App\Http\Controllers\Auth\BlueskyController;
use App\Http\Controllers\Auth\DiscordController;
use App\Http\Controllers\Auth\FacebookController;
use App\Http\Controllers\Auth\GoogleBusinessController;
use App\Http\Controllers\Auth\InstagramController;
use App\Http\Controllers\Auth\InstagramFacebookController;
use App\Http\Controllers\Auth\LinkedInController;
use App\Http\Controllers\Auth\MastodonController;
use App\Http\Controllers\Auth\PinterestController;
use App\Http\Controllers\Auth\SocialConnectionController;
use App\Http\Controllers\Auth\SocialController;
use App\Http\Controllers\Auth\TelegramController;
use App\Http\Controllers\Auth\ThreadsController;
use App\Http\Controllers\Auth\TikTokController;
use App\Http\Controllers\Auth\XController;
use App\Http\Controllers\Auth\YouTubeController;
use App\Http\Middleware\App\EnsureAccountReady;
use App\Http\Middleware\App\EnsureChannelsReviewed;
use App\Http\Middleware\App\EnsureHasWorkspace;
use App\Http\Middleware\App\EnsureReviewingChannels;
use App\Http\Middleware\EnsureWalletEnabled;
use App\Support\TemplateLibrary;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;

Route::middleware(['auth'])->group(function () {

    Route::get('/', function () {
        return redirect()->route('app.calendar');
    })->name('app.home');

    Route::get('subscribe', [BillingController::class, 'subscribe'])->name('app.subscribe');
    Route::get('welcome', fn () => redirect()->route('app.welcome.persona'))->name('app.welcome');
    Route::get('welcome/persona', [WelcomeController::class, 'persona'])->name('app.welcome.persona');
    Route::post('welcome/persona', [WelcomeController::class, 'storePersona'])->name('app.welcome.persona.store');
    Route::get('welcome/goals', [WelcomeController::class, 'goals'])->name('app.welcome.goals');
    Route::post('welcome/goals', [WelcomeController::class, 'storeGoals'])->name('app.welcome.goals.store');
    Route::get('welcome/software', [WelcomeController::class, 'software'])->name('app.welcome.software');
    Route::post('welcome/software', [WelcomeController::class, 'storeSoftware'])->name('app.welcome.software.store');
    Route::get('welcome/plan', [WelcomeController::class, 'plan'])->name('app.welcome.plan');
    Route::post('welcome/plan', [WelcomeController::class, 'storePlan'])
        ->middleware('throttle:6,1')
        ->name('app.welcome.plan.store');
    Route::post('referral-source', [ReferralSourceController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('app.referral-source.store');
    Route::post('changelog/{changelogEntry}/views', [ChangelogEntryViewController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('app.changelog.views.store');
    Route::put('changelog/{changelogEntry}/reaction', [ChangelogEntryReactionController::class, 'update'])
        ->middleware('throttle:60,1')
        ->name('app.changelog.reaction.update');
    Route::get('welcome/subscription-required', [WelcomeController::class, 'subscriptionRequired'])->name('app.welcome.subscription-required');
    Route::get('billing/processing', [BillingController::class, 'processing'])->name('app.billing.processing');

    Route::get('workspaces/create', [WorkspaceController::class, 'create'])->name('app.workspaces.create');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->name('app.workspaces.store');
});

Route::middleware(['auth'])->group(function () {
    // Starting a connection reads the user's current workspace, so these require
    // one — during onboarding they redirect to workspace creation. Disconnecting
    // lives here too (and not behind EnsureAccountReady) so it works before a
    // subscription exists; the controller still authorizes workspace ownership.
    Route::middleware(EnsureHasWorkspace::class)->group(function () {
        Route::get('connect/linkedin', [LinkedInController::class, 'connect'])->name('app.social.linkedin.connect');
        Route::post('channels/{account}/posting-schedule/generate', [ChannelPostingScheduleController::class, 'generate'])->name('app.channels.posting-schedule.generate');
        Route::get('connect/x', [XController::class, 'connect'])->name('app.social.x.connect');
        Route::get('connect/tiktok', [TikTokController::class, 'connect'])->name('app.social.tiktok.connect');
        Route::get('connect/youtube', [YouTubeController::class, 'connect'])->name('app.social.youtube.connect');
        Route::get('connect/facebook', [FacebookController::class, 'connect'])->name('app.social.facebook.connect');
        Route::get('connect/instagram', [InstagramController::class, 'connect'])->name('app.social.instagram.connect');
        Route::get('connect/instagram-facebook', [InstagramFacebookController::class, 'connect'])->name('app.social.instagram-facebook.connect');
        Route::get('connect/threads', [ThreadsController::class, 'connect'])->name('app.social.threads.connect');
        Route::get('connect/pinterest', [PinterestController::class, 'connect'])->name('app.social.pinterest.connect');
        Route::get('connect/bluesky', [BlueskyController::class, 'connect'])->name('app.social.bluesky.connect');
        Route::post('connect/bluesky', [BlueskyController::class, 'store'])->name('app.social.bluesky.store');
        Route::get('connect/mastodon', [MastodonController::class, 'connect'])->name('app.social.mastodon.connect');
        Route::post('connect/mastodon', [MastodonController::class, 'authorizeInstance'])->name('app.social.mastodon.authorize');
        Route::post('connect/telegram', [TelegramController::class, 'connect'])->name('app.social.telegram.connect');
        Route::get('connect/discord', [DiscordController::class, 'connect'])->name('app.social.discord.connect');
        Route::get('connect/google-business', [GoogleBusinessController::class, 'connect'])->name('app.social.google-business.connect');

        Route::delete('channels/{account}', [SocialController::class, 'disconnect'])->name('app.channels.disconnect');
    });

    // OAuth callbacks and the confirmation page resolve their workspace from the
    // pending connection stored when the flow started. They run without the
    // current-workspace gate so a momentarily missing current workspace cannot
    // send the user elsewhere mid-connection.
    Route::get('connect/{platform}/finish', [SocialConnectionController::class, 'show'])->name('app.social.connect.show');
    Route::post('connect/{platform}/finish', [SocialConnectionController::class, 'store'])->name('app.social.connect.finish');

    Route::get('accounts/linkedin/callback', [LinkedInController::class, 'callback'])->name('app.social.linkedin.callback');

    Route::get('accounts/x/callback', [XController::class, 'callback'])->name('app.social.x.callback');

    Route::get('accounts/tiktok/callback', [TikTokController::class, 'callback'])->name('app.social.tiktok.callback');

    Route::get('accounts/youtube/callback', [YouTubeController::class, 'callback'])->name('app.social.youtube.callback');

    Route::get('accounts/facebook/callback', [FacebookController::class, 'callback'])->name('app.social.facebook.callback');

    Route::get('accounts/instagram/callback', [InstagramController::class, 'callback'])->name('app.social.instagram.callback');

    Route::get('accounts/instagram-facebook/callback', [InstagramFacebookController::class, 'callback'])->name('app.social.instagram-facebook.callback');

    Route::get('accounts/threads/callback', [ThreadsController::class, 'callback'])->name('app.social.threads.callback');

    Route::get('accounts/pinterest/callback', [PinterestController::class, 'callback'])->name('app.social.pinterest.callback');

    Route::get('accounts/mastodon/callback', [MastodonController::class, 'callback'])->name('app.social.mastodon.callback');

    Route::get('accounts/discord/callback', [DiscordController::class, 'callback'])->name('app.social.discord.callback');

    Route::get('accounts/google-business/callback', [GoogleBusinessController::class, 'callback'])->name('app.social.google-business.callback');
});

Route::middleware(['auth', EnsureAccountReady::class, EnsureHasWorkspace::class, EnsureChannelsReviewed::class])->group(function () {
    Route::get('favicon/{domain}', FaviconController::class)->where('domain', '.*')->name('app.favicon');

    // Discord — live lookups for the composer (channel picker + mention autocomplete).
    // Throttled because they proxy the shared bot's (rate-limited) Discord API.
    Route::get('discord/accounts/{account}/channels', [AppDiscordController::class, 'channels'])
        ->middleware('throttle:60,1')
        ->name('app.discord.channels');
    Route::get('discord/accounts/{account}/mentions', [AppDiscordController::class, 'mentions'])
        ->middleware('throttle:60,1')
        ->name('app.discord.mentions');

    Route::middleware(EnsureFeaturesAreActive::using(Inbox::class))->group(function (): void {
        Route::get('inbox', [InboxConversationController::class, 'index'])->name('app.inbox.index');
        Route::get('inbox/list', [InboxListController::class, 'index'])->name('app.inbox.list.index');
        Route::get('inbox/conversations/{conversation}', [InboxConversationController::class, 'show'])->name('app.inbox.conversations.show');
        Route::post('inbox/conversations/{conversation}/messages', [InboxConversationMessageController::class, 'store'])->name('app.inbox.conversations.messages.store');
        Route::post('inbox/messages/{message}/replies', [InboxReplyController::class, 'store'])->name('app.inbox.replies.store');
        Route::post('inbox/messages/{message}/retry', [InboxMessageController::class, 'retry'])->name('app.inbox.messages.retry');
        Route::delete('inbox/replies/{message}', [InboxReplyController::class, 'destroy'])->name('app.inbox.replies.destroy');
        Route::post('inbox/resolutions', [InboxResolutionController::class, 'store'])->name('app.inbox.resolutions.store');
        Route::delete('inbox/messages/{message}/resolution', [InboxResolutionController::class, 'destroy'])->name('app.inbox.resolutions.destroy');
        Route::post('inbox/channels/{socialAccount}/sync', [InboxChannelSyncController::class, 'store'])->middleware('throttle:inbox-sync')->name('app.inbox.channel-sync.store');
        Route::get('channels/{account}/inbox', [ChannelInboxController::class, 'index'])->name('app.channels.inbox');
        Route::get('channels/{account}/inbox/list', [ChannelInboxListController::class, 'index'])->name('app.channels.inbox.list');
        Route::get('channels/{account}/inbox/conversations/{conversation}', [ChannelInboxController::class, 'show'])->name('app.channels.inbox.conversations.show');
        Route::put('channels/{account}/x-inbox', [ChannelXInboxController::class, 'update'])->middleware(EnsureWalletEnabled::class)->name('app.channels.x-inbox.update');
        Route::get('settings/workspace/canned-responses', [InboxCannedResponseController::class, 'index'])->name('app.inbox.canned-responses.index');
        Route::post('settings/workspace/canned-responses', [InboxCannedResponseController::class, 'store'])->name('app.inbox.canned-responses.store');
        Route::put('settings/workspace/canned-responses/{cannedResponse}', [InboxCannedResponseController::class, 'update'])->name('app.inbox.canned-responses.update');
        Route::delete('settings/workspace/canned-responses/{cannedResponse}', [InboxCannedResponseController::class, 'destroy'])->name('app.inbox.canned-responses.destroy');
    });

    Route::get('instagram/accounts/{account}/audio', [InstagramAudioController::class, 'index'])
        ->middleware('throttle:60,1')
        ->name('app.instagram.audio.index');
    Route::get('instagram/accounts/{account}/audio/{audioId}', [InstagramAudioController::class, 'show'])
        ->whereNumber('audioId')
        ->middleware('throttle:60,1')
        ->name('app.instagram.audio.show');

    Route::get('pinterest/accounts/{account}/boards', [PinterestBoardController::class, 'index'])
        ->middleware('throttle:30,1')
        ->name('app.pinterest.boards.index');
    Route::post('pinterest/accounts/{account}/boards', [PinterestBoardController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('app.pinterest.boards.store');

    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('app.workspaces.index');
    Route::post('workspaces/{workspace}/switch', [WorkspaceController::class, 'switch'])->name('app.workspaces.switch');
    Route::delete('workspaces/{workspace}', [WorkspaceController::class, 'destroy'])->name('app.workspaces.destroy');

    Route::get('settings/workspace', [WorkspaceController::class, 'settings'])->name('app.workspace.settings');
    Route::put('settings/workspace', [WorkspaceController::class, 'updateSettings'])->name('app.workspace.settings.update');
    Route::post('settings/workspace/logo', [WorkspaceController::class, 'uploadLogo'])->name('app.workspace.upload-logo');
    Route::delete('settings/workspace/logo', [WorkspaceController::class, 'deleteLogo'])->name('app.workspace.delete-logo');

    Route::get('settings/workspace/channels', [ChannelController::class, 'index'])->name('app.workspace.channels');
    Route::put('settings/workspace/channels/order', [ChannelController::class, 'reorder'])->name('app.channels.reorder');
    Route::post('channels/connect-check', [ChannelConnectCheckController::class, 'store'])->middleware('throttle:30,1')->name('app.channels.connect-check.store');
    Route::get('channels/{account}/publish', [ChannelController::class, 'publish'])->name('app.channels.publish');
    Route::get('channels/{account}/grid', [ChannelController::class, 'grid'])->name('app.channels.grid');
    Route::get('channels/{account}/calendar/{view?}', [ChannelController::class, 'calendar'])
        ->where('view', 'days|week|month')
        ->name('app.channels.calendar');
    Route::get('channels/{account}/board', [ChannelController::class, 'board'])->name('app.channels.board');
    Route::get('channels/{account}/insights', [ChannelController::class, 'insights'])->name('app.channels.insights');
    Route::get('channels/{account}/insights/download/{format}', [ChannelController::class, 'downloadInsights'])
        ->whereIn('format', ExportFormat::values())
        ->name('app.channels.insights.download');
    Route::get('channels/{account}/settings', [ChannelController::class, 'settings'])->name('app.channels.settings');
    Route::put('channels/{account}/posting-schedule', [ChannelPostingScheduleController::class, 'update'])->name('app.channels.posting-schedule.update');
    Route::post('channels/{account}/posting-schedule/copy', [ChannelPostingScheduleController::class, 'copy'])->name('app.channels.posting-schedule.copy');
    Route::put('channels/{account}/queue/order', [ChannelQueueController::class, 'reorder'])->name('app.channels.queue.order');
    Route::put('channels/{account}/queue/slot', [ChannelQueueController::class, 'moveToSlot'])->name('app.channels.queue.slot');
    Route::put('channels/{account}/x-analytics', [ChannelXAnalyticsController::class, 'update'])->middleware(EnsureWalletEnabled::class)->name('app.channels.x-analytics.update');

    Route::get('insights', [InsightsController::class, 'index'])->name('app.insights');
    Route::get('insights/download/{format}', [InsightsController::class, 'download'])
        ->whereIn('format', ExportFormat::values())
        ->name('app.insights.download');
    Route::get('insights/publications/{publication}/details', [InsightsController::class, 'publication'])
        ->whereUuid('publication')
        ->name('app.insights.publications.details');

    Route::get('schedule', [PostController::class, 'index'])->name('app.posts.index');
    Route::get('schedule/calendar/{view?}', [PostController::class, 'calendar'])
        ->where('view', 'days|week|month')
        ->name('app.calendar');
    Route::get('schedule/board', [PostController::class, 'board'])->name('app.posts.board');

    Route::get('posts/composer/live', ComposerLiveDataController::class)->name('app.posts.composer.live');
    Route::get('posts/composer/accounts/{account}', [ComposerAccountDataController::class, 'show'])->name('app.posts.composer.account');
    Route::get('posts/composer/accounts/{account}/taken-slots', [ComposerAccountDataController::class, 'takenSlots'])->name('app.posts.composer.taken-slots');
    Route::get('posts/create', [PostController::class, 'create'])->name('app.posts.create');
    Route::post('posts', [PostController::class, 'store'])->name('app.posts.store');
    Route::get('posts/{post}/edit', [PostController::class, 'edit'])->name('app.posts.edit');
    Route::put('posts/{post}', [PostController::class, 'update'])->name('app.posts.update');
    Route::put('posts/{post}/schedule', [PostScheduleController::class, 'update'])->name('app.posts.schedule.update');
    Route::put('posts/{post}/approve', [PostApprovalController::class, 'approve'])->name('app.posts.approve');
    Route::put('posts/{post}/reject', [PostApprovalController::class, 'reject'])->name('app.posts.reject');
    Route::patch('posts/{post}/labels', [PostLabelController::class, 'update'])->name('app.posts.labels.update');
    Route::patch('posts/{post}/recurrence', [PostRecurrenceController::class, 'update'])->name('app.posts.recurrence.update');
    Route::delete('posts/{post}/recurrence', [PostRecurrenceController::class, 'destroy'])->name('app.posts.recurrence.destroy');
    Route::get('posts/{post}/group', [PostGroupController::class, 'show'])->name('app.posts.group.show');
    Route::delete('posts/{post}', [PostController::class, 'destroy'])->name('app.posts.destroy');
    Route::post('posts/{post}/retry', [PostRetryController::class, 'store'])->name('app.posts.retry.store');
    Route::post('posts/link-preview', LinkPreviewController::class)
        ->middleware('throttle:30,1')
        ->name('app.posts.link-preview');
    Route::post('posts/link-preview/media', LinkPreviewMediaController::class)
        ->middleware('throttle:media-imports')
        ->name('app.posts.link-preview-media');

    Route::post('posts/ai/assist', PostAiAssistantController::class)
        ->middleware('throttle:10,1')
        ->name('app.posts.ai.assist');
    Route::post('posts/ai/alt-text', MediaAltTextController::class)
        ->middleware('throttle:10,1')
        ->name('app.posts.ai.alt-text');

    Route::get('posts/{post}/notes/mentionables', [PostNoteMentionableController::class, 'index'])->name('app.posts.notes.mentionables.index');
    Route::post('posts/{post}/notes', [PostNoteController::class, 'store'])->name('app.posts.notes.store');
    Route::get('posts/{post}/notes/{note}', [PostNoteController::class, 'show'])->name('app.posts.notes.show');
    Route::put('posts/{post}/notes/{note}', [PostNoteController::class, 'update'])->name('app.posts.notes.update');
    Route::delete('posts/{post}/notes/{note}', [PostNoteController::class, 'destroy'])->name('app.posts.notes.destroy');
    Route::put('posts/{post}/notes/{note}/reactions', [PostNoteReactionController::class, 'update'])->name('app.posts.notes.reactions.update');
    Route::delete('posts/{post}/notes/{note}/reactions', [PostNoteReactionController::class, 'destroy'])->name('app.posts.notes.reactions.destroy');

    Route::get('settings/workspace/members', [WorkspaceInviteController::class, 'index'])->name('app.members');
    Route::post('settings/workspace/members/invites', [WorkspaceInviteController::class, 'store'])->name('app.invites.store');
    Route::delete('settings/workspace/members/invites/{invite}', [WorkspaceInviteController::class, 'destroy'])->name('app.invites.destroy');
    Route::delete('settings/workspace/members/{user}', [WorkspaceInviteController::class, 'removeMember'])->name('app.members.remove');
    Route::put('settings/workspace/members/{user}', [WorkspaceInviteController::class, 'updateMember'])->name('app.members.update');

    Route::get('settings/workspace/signatures', [WorkspaceSignatureController::class, 'index'])->name('app.signatures.index');
    Route::post('settings/workspace/signatures', [WorkspaceSignatureController::class, 'store'])->name('app.signatures.store');
    Route::put('settings/workspace/signatures/{signature}', [WorkspaceSignatureController::class, 'update'])->name('app.signatures.update');
    Route::delete('settings/workspace/signatures/{signature}', [WorkspaceSignatureController::class, 'destroy'])->name('app.signatures.destroy');

    Route::post('media/chunked', [MediaUploadController::class, 'storeChunked'])->name('app.media.store-chunked');
    Route::get('media/{media}/file', [MediaFileController::class, 'show'])->whereUuid('media')->name('app.media.file');
    Route::get('media/giphy/search', [GiphyController::class, 'search'])
        ->middleware('throttle:giphy')
        ->name('app.media.giphy.search');
    Route::get('media/giphy/trending', [GiphyController::class, 'trending'])
        ->middleware('throttle:giphy')
        ->name('app.media.giphy.trending');
    Route::get('media/webdav/browse', [WebdavMediaController::class, 'browse'])
        ->middleware('throttle:webdav')
        ->name('app.media.webdav.browse');
    Route::get('media/unsplash/search', [UnsplashController::class, 'search'])
        ->middleware('throttle:unsplash')
        ->name('app.media.unsplash.search');
    Route::get('media/unsplash/trending', [UnsplashController::class, 'trending'])
        ->middleware('throttle:unsplash')
        ->name('app.media.unsplash.trending');
    Route::post('media/imports', [MediaImportController::class, 'store'])
        ->middleware('throttle:media-imports')
        ->name('app.media.imports.store');
    Route::get('media/imports/{import}', [MediaImportController::class, 'show'])->whereUuid('import')->name('app.media.imports.show');
    Route::get('media/google-photos/sessions/{session}', [GooglePhotosSessionController::class, 'show'])
        ->where('session', GooglePhotosSessionController::SESSION_ROUTE_PATTERN)
        ->middleware('throttle:google-photos-polling')
        ->name('app.media.google-photos.sessions.show');
    Route::delete('media/google-photos/sessions/{session}', [GooglePhotosSessionController::class, 'destroy'])
        ->where('session', GooglePhotosSessionController::SESSION_ROUTE_PATTERN)
        ->name('app.media.google-photos.sessions.destroy');

    Route::get('integrations/google/start', [GoogleMediaController::class, 'start'])
        ->middleware('throttle:media-imports')
        ->name('app.integrations.google.start');
    Route::get('integrations/google/callback', [GoogleMediaController::class, 'callback'])
        ->middleware('throttle:media-imports')
        ->name('app.integrations.google.callback');
    Route::post('integrations/google/returns/{nonce}', [GoogleMediaController::class, 'claim'])
        ->where('nonce', '[A-Za-z0-9_-]{16,64}')
        ->middleware('throttle:60,1')
        ->name('app.integrations.google.returns.claim');

    Route::get('integrations/canva/designs/create', [CanvaController::class, 'createDesign'])
        ->middleware('throttle:media-imports')
        ->name('app.integrations.canva.designs.create');
    Route::get('integrations/canva/designs/edit', [CanvaController::class, 'editDesign'])
        ->middleware('throttle:media-imports')
        ->name('app.integrations.canva.designs.edit');
    Route::get('integrations/canva/callback', [CanvaController::class, 'callback'])->name('app.integrations.canva.callback');
    Route::get('integrations/canva/return', [CanvaController::class, 'return'])->name('app.integrations.canva.return');
    Route::get('integrations/canva/returns/{nonce}', [CanvaController::class, 'showReturn'])
        ->where('nonce', '[A-Za-z0-9_-]{16,64}')
        ->middleware('throttle:60,1')
        ->name('app.integrations.canva.returns.show');

    Route::post('create/idea-stages', [IdeaStageController::class, 'store'])->name('app.create.idea-stages.store');
    Route::put('create/idea-stages/order', [IdeaStageController::class, 'reorder'])->name('app.create.idea-stages.reorder');
    Route::put('create/idea-stages/{ideaStage}', [IdeaStageController::class, 'update'])->whereUuid('ideaStage')->name('app.create.idea-stages.update');
    Route::delete('create/idea-stages/{ideaStage}', [IdeaStageController::class, 'destroy'])->whereUuid('ideaStage')->name('app.create.idea-stages.destroy');

    Route::get('create/ideas', [IdeaController::class, 'index'])->name('app.create.ideas.index');
    Route::get('create/ideas/new', [IdeaController::class, 'create'])->name('app.create.ideas.create');
    Route::post('create/ideas/generate', IdeaGenerateController::class)->middleware('throttle:10,1')->name('app.create.ideas.generate');
    Route::get('create/ideas/{idea}', [IdeaController::class, 'show'])->whereUuid('idea')->name('app.create.ideas.show');
    Route::post('create/ideas', [IdeaController::class, 'store'])->name('app.create.ideas.store');
    Route::delete('create/ideas', [IdeaController::class, 'bulkDestroy'])->name('app.create.ideas.bulk-destroy');
    Route::put('create/ideas/{idea}', [IdeaController::class, 'update'])->whereUuid('idea')->name('app.create.ideas.update');
    Route::delete('create/ideas/{idea}', [IdeaController::class, 'destroy'])->whereUuid('idea')->name('app.create.ideas.destroy');
    Route::post('create/ideas/{idea}/duplicate', [IdeaController::class, 'duplicate'])->whereUuid('idea')->name('app.create.ideas.duplicate');
    Route::put('create/ideas/{idea}/move', [IdeaController::class, 'move'])->whereUuid('idea')->name('app.create.ideas.move');

    Route::get('create/feeds', [RssFeedController::class, 'index'])->name('app.create.feeds.index');
    Route::get('create/feeds/collections/{rssFeedCollection}', [RssFeedController::class, 'collection'])->whereUuid('rssFeedCollection')->name('app.create.feeds.collections.show');
    Route::get('create/feeds/{rssFeed}', [RssFeedController::class, 'show'])->whereUuid('rssFeed')->name('app.create.feeds.show');
    Route::post('create/feeds', [RssFeedController::class, 'store'])->middleware('throttle:20,1')->name('app.create.feeds.store');
    Route::post('create/feeds/refresh', [RssFeedController::class, 'refresh'])->middleware('throttle:12,1')->name('app.create.feeds.refresh');
    Route::put('create/feeds/{rssFeed}', [RssFeedController::class, 'update'])->whereUuid('rssFeed')->name('app.create.feeds.update');
    Route::delete('create/feeds/{rssFeed}', [RssFeedController::class, 'destroy'])->whereUuid('rssFeed')->name('app.create.feeds.destroy');
    Route::post('create/feed-collections', [RssFeedCollectionController::class, 'store'])->name('app.create.feed-collections.store');
    Route::put('create/feed-collections/{rssFeedCollection}', [RssFeedCollectionController::class, 'update'])->whereUuid('rssFeedCollection')->name('app.create.feed-collections.update');
    Route::delete('create/feed-collections/{rssFeedCollection}', [RssFeedCollectionController::class, 'destroy'])->whereUuid('rssFeedCollection')->name('app.create.feed-collections.destroy');
    Route::post('create/feed-items/{rssFeedItem}/import-image', [RssFeedItemController::class, 'importImage'])->whereUuid('rssFeedItem')->middleware('throttle:30,1')->name('app.create.feed-items.import-image');
    Route::post('create/feed-items/{rssFeedItem}/idea', [RssFeedItemController::class, 'saveAsIdea'])->whereUuid('rssFeedItem')->middleware('throttle:30,1')->name('app.create.feed-items.idea');

    Route::get('create/templates', [PostTemplateController::class, 'index'])->name('app.create.templates.index');
    Route::get('create/templates/picker', PostTemplatePickerController::class)->name('app.create.templates.picker');
    Route::post('create/templates/library/{key}/duplicate', [LibraryTemplateController::class, 'duplicate'])->whereIn('key', TemplateLibrary::keys())->name('app.create.templates.library.duplicate');
    Route::post('create/templates', [PostTemplateController::class, 'store'])->name('app.create.templates.store');
    Route::put('create/templates/{postTemplate}', [PostTemplateController::class, 'update'])->whereUuid('postTemplate')->name('app.create.templates.update');
    Route::delete('create/templates/{postTemplate}', [PostTemplateController::class, 'destroy'])->whereUuid('postTemplate')->name('app.create.templates.destroy');
    Route::post('create/templates/{postTemplate}/duplicate', [PostTemplateController::class, 'duplicate'])->whereUuid('postTemplate')->name('app.create.templates.duplicate');

    Route::get('settings/workspace/labels', [WorkspaceLabelController::class, 'index'])->name('app.labels.index');
    Route::post('settings/workspace/labels', [WorkspaceLabelController::class, 'store'])->name('app.labels.store');
    Route::put('settings/workspace/labels/{label}', [WorkspaceLabelController::class, 'update'])->name('app.labels.update');
    Route::delete('settings/workspace/labels/{label}', [WorkspaceLabelController::class, 'destroy'])->name('app.labels.destroy');

    Route::get('settings/workspace/api-keys', [ApiKeyController::class, 'index'])->name('app.api-keys.index');
    Route::post('settings/workspace/api-keys', [ApiKeyController::class, 'store'])->name('app.api-keys.store');
    Route::post('settings/workspace/api-keys/{tokenId}/regenerate', [ApiKeyController::class, 'regenerate'])->name('app.api-keys.regenerate');
    Route::delete('settings/workspace/api-keys/{tokenId}', [ApiKeyController::class, 'destroy'])->name('app.api-keys.destroy');

    Route::get('settings/workspace/integrations', [IntegrationController::class, 'index'])->name('app.integrations.index');
    Route::get('settings/workspace/integrations/{integration}', [IntegrationController::class, 'show'])->name('app.integrations.show');

    Route::get('settings/workspace/mcp', [McpSettingsController::class, 'index'])->name('app.mcp.index');
    Route::delete('settings/workspace/mcp/{client}', [McpSettingsController::class, 'disconnect'])->name('app.mcp.disconnect');
    Route::get('settings/workspace/mcp/prompt', [McpPromptController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('app.mcp.prompt.show');
    Route::post('settings/workspace/mcp/prompt', [McpPromptController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('app.mcp.prompt.store');

    Route::post('tours', [TourController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('app.tours.store');

    Route::get('repurposes', [RepurposeController::class, 'index'])->name('app.repurposes.index');
    Route::post('repurposes', [RepurposeController::class, 'store'])->name('app.repurposes.store');
    Route::get('repurposes/{repurpose}', [RepurposeController::class, 'show'])->name('app.repurposes.show');
    Route::put('repurposes/{repurpose}', [RepurposeController::class, 'update'])->name('app.repurposes.update');
    Route::post('repurposes/{repurpose}/activate', [RepurposeController::class, 'activate'])->name('app.repurposes.activate');
    Route::post('repurposes/{repurpose}/pause', [RepurposeController::class, 'pause'])->name('app.repurposes.pause');
    Route::post('repurposes/{repurpose}/resume', [RepurposeController::class, 'resume'])->name('app.repurposes.resume');
    Route::post('repurposes/{repurpose}/disable', [RepurposeController::class, 'disable'])->name('app.repurposes.disable');
    Route::delete('repurposes/{repurpose}', [RepurposeController::class, 'destroy'])->name('app.repurposes.destroy');

    Route::get('settings/workspace/webhooks', [WebhookController::class, 'index'])->name('app.webhooks.index');
    Route::post('settings/workspace/webhooks', [WebhookController::class, 'store'])->name('app.webhooks.store');
    Route::get('settings/workspace/webhooks/{webhook}', [WebhookController::class, 'show'])->name('app.webhooks.show');
    Route::put('settings/workspace/webhooks/{webhook}', [WebhookController::class, 'update'])->name('app.webhooks.update');
    Route::post('settings/workspace/webhooks/{webhook}/send-test', [WebhookController::class, 'sendTest'])->name('app.webhooks.send-test');
    Route::post('settings/workspace/webhooks/{webhook}/rotate-secret', [WebhookController::class, 'rotateSecret'])->name('app.webhooks.rotate-secret');
    Route::post('settings/workspace/webhooks/{webhook}/logs/{webhookLog}/replay', [WebhookController::class, 'replay'])->name('app.webhooks.replay');
    Route::delete('settings/workspace/webhooks/{webhook}', [WebhookController::class, 'destroy'])->name('app.webhooks.destroy');

    Route::get('settings/account/billing', [BillingController::class, 'index'])->name('app.billing.index');
    Route::get('settings/account/billing/portal', [BillingController::class, 'portal'])->name('app.billing.portal');
    Route::get('settings/account/billing/invoices/{invoice}', [BillingInvoiceController::class, 'show'])->name('app.billing.invoices.show');
    Route::post('settings/account/billing/checkout', [BillingController::class, 'checkout'])->name('app.billing.checkout');
    Route::get('settings/account/billing/channels/preview', [ChannelChargeController::class, 'show'])->middleware('throttle:30,1')->name('app.billing.channels.preview');
    Route::post('settings/account/billing/channels/move', [ChannelPlanController::class, 'store'])->name('app.billing.channels.move.store');
    Route::middleware(EnsureReviewingChannels::class)->group(function () {
        Route::get('settings/account/billing/channels/review', [ChannelReviewController::class, 'show'])->name('app.billing.channels.review');
        Route::post('settings/account/billing/channels/review/move', [ChannelReviewController::class, 'move'])->name('app.billing.channels.review.move');
        Route::delete('settings/account/billing/channels/review', [ChannelReviewController::class, 'destroy'])->name('app.billing.channels.review.destroy');
        Route::post('settings/account/billing/channels/review/cancel', [ChannelReviewController::class, 'cancel'])->name('app.billing.channels.review.cancel');
    });
    Route::middleware(EnsureWalletEnabled::class)->group(function (): void {
        Route::post('settings/account/billing/wallet/top-up', [WalletTopUpController::class, 'store'])->name('app.billing.wallet.top-up.store');
        Route::put('settings/account/billing/wallet/auto-top-up', [WalletAutoTopUpController::class, 'update'])->name('app.billing.wallet.auto-top-up.update');
    });

});

Route::middleware(['auth'])->group(function () {
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('app.profile.edit');
    Route::put('settings/profile', [ProfileController::class, 'update'])->name('app.profile.update');
    Route::post('settings/profile/photo', [ProfileController::class, 'uploadPhoto'])->name('app.profile.upload-photo');
    Route::delete('settings/profile/photo', [ProfileController::class, 'deletePhoto'])->name('app.profile.delete-photo');
    Route::put('settings/language', [ProfileController::class, 'updateLanguage'])->name('app.profile.language');
    Route::get('settings/preferences', [PreferencesController::class, 'edit'])->name('app.settings.preferences');
    Route::patch('settings/preferences', [PreferencesController::class, 'update'])->name('app.settings.preferences.update');
});

Route::middleware(['auth'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('app.profile.destroy');

    Route::put('settings/profile/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('app.profile.password.update');
    Route::delete('settings/profile/sessions', [SessionController::class, 'destroyOthers'])
        ->name('app.profile.sessions.destroy-others');
    Route::get('settings/profile/connected-accounts/{provider}/connect', [ConnectedAccountController::class, 'connect'])
        ->name('app.profile.connected-accounts.connect');
    Route::delete('settings/profile/connected-accounts/{provider}', [ConnectedAccountController::class, 'destroy'])
        ->name('app.profile.connected-accounts.destroy');

    Route::get('settings/profile/notifications', [NotificationPreferenceController::class, 'edit'])->name('app.notifications.preferences');
    Route::patch('settings/profile/notifications', [NotificationPreferenceController::class, 'update'])->name('app.notifications.preferences.update');
});
