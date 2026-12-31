<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Mcp\ListChatGptEgressRanges;
use App\Models\AccessToken;
use App\Models\Account;
use App\Models\Activity;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\ChangelogEntry;
use App\Models\ChangelogEntryView;
use App\Models\Idea;
use App\Models\IdeaStage;
use App\Models\InboxCannedResponse;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\InboxSyncState;
use App\Models\Invite;
use App\Models\Invoice;
use App\Models\Media;
use App\Models\MediaSourceConnection;
use App\Models\NotificationPreference;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\Post;
use App\Models\PostNote;
use App\Models\PostNoteReaction;
use App\Models\PostTemplate;
use App\Models\Repurpose;
use App\Models\RepurposeItem;
use App\Models\RssFeed;
use App\Models\RssFeedCollection;
use App\Models\RssFeedItem;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use App\Models\WorkspaceSignature;
use App\Services\PostHogService;
use App\Socialite\DiscordProvider;
use App\Socialite\InstagramProvider;
use App\Socialite\LinkedInPageExtendSocialite;
use App\Socialite\TikTokProvider;
use App\Support\Analytics\AnalyticsRateLimits;
use App\Support\Auth\PasswordRequirements;
use App\Support\Inbox\DeliveryAttempt;
use App\Support\Inbox\HostRequests;
use App\Support\Mail\CurrentQueueJob;
use App\Support\Mail\SendKitRateLimit;
use App\Support\Mail\SendKitRateLimitedTransport;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Nightwatch\Facades\Nightwatch;
use Laravel\Nightwatch\Records\Query;
use Laravel\Pennant\Feature;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use PostHog\PostHog;
use SendKit\Client;
use SendKit\Laravel\Transport\SendKitTransport;
use SocialiteProviders\Facebook\FacebookExtendSocialite;
use SocialiteProviders\LinkedIn\LinkedInExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Pinterest\PinterestExtendSocialite;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureFeatureFlags();
        $this->configureHttp();
        $this->configureMorphMap();
        $this->configureNightwatch();
        $this->configurePostHog();
        $this->configureRateLimiting();
        $this->configureSendKitMail();
        $this->configureSocialite();

        Cashier::useCustomerModel(Account::class);
        Cashier::useSubscriptionModel(Subscription::class);
        Cashier::useSubscriptionItemModel(SubscriptionItem::class);
        Cashier::keepPastDueSubscriptionsActive();
    }

    /**
     * Jobs, commands and scheduled tasks send only their slow queries: the queue
     * runs millions of fast ones a month, and each would count as an event. Web
     * requests keep every query, since they are already sampled.
     */
    protected function configureNightwatch(): void
    {
        if (! config('nightwatch.enabled')) {
            return;
        }

        $slowQueryMicroseconds = config('nightwatch.filtering.slow_query_ms') * 1000;

        Nightwatch::rejectQueries(fn (Query $query): bool => $this->app->runningInConsole()
            && $query->duration < $slowQueryMicroseconds);
    }

    protected function configureHttp(): void
    {
        Http::globalMiddleware(DeliveryAttempt::middleware());
        Event::listen(RequestSending::class, fn (RequestSending $event) => app(HostRequests::class)->record($event));
    }

    protected function configureSendKitMail(): void
    {
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => CurrentQueueJob::set($event->job));
        Event::listen(JobAttempted::class, fn () => CurrentQueueJob::set(null));

        Queue::createPayloadUsing(function (?string $connection, ?string $queue, array $payload): array {
            if (! SendKitRateLimit::shouldRetryQueuedMail(data_get($payload, 'data.commandName'))) {
                return [];
            }

            return SendKitRateLimit::queuedMailPayload();
        });

        Mail::extend('sendkit', fn (): SendKitRateLimitedTransport => new SendKitRateLimitedTransport(
            new SendKitTransport($this->app->make(Client::class)),
        ));
    }

    protected function configureFeatureFlags(): void
    {
        Feature::useMorphMap();
        Feature::discover();
        Feature::resolveScopeUsing(fn (): ?Account => Auth::user()?->currentWorkspace?->account);
        EnsureFeaturesAreActive::whenInactive(fn (): never => abort(Response::HTTP_FORBIDDEN, __('common.feature_unavailable')));
    }

    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap([
            'accessToken' => AccessToken::class,
            'activity' => Activity::class,
            'account' => Account::class,
            'analyticsAccountDailySnapshot' => AnalyticsAccountDailySnapshot::class,
            'analyticsPublication' => AnalyticsPublication::class,
            'analyticsPublicationDailySnapshot' => AnalyticsPublicationDailySnapshot::class,
            'analyticsSyncState' => AnalyticsSyncState::class,
            'changelogEntry' => ChangelogEntry::class,
            'changelogEntryView' => ChangelogEntryView::class,
            'idea' => Idea::class,
            'ideaStage' => IdeaStage::class,
            'inboxConversation' => InboxConversation::class,
            'inboxMessage' => InboxMessage::class,
            'inboxPendingMessage' => InboxPendingMessage::class,
            'inboxSyncState' => InboxSyncState::class,
            'invite' => Invite::class,
            'invoice' => Invoice::class,
            'media' => Media::class,
            'mediaSourceConnection' => MediaSourceConnection::class,
            'notificationPreference' => NotificationPreference::class,
            'offer' => Offer::class,
            'plan' => Plan::class,
            'post' => Post::class,
            'repurpose' => Repurpose::class,
            'repurposeItem' => RepurposeItem::class,
            'rssFeed' => RssFeed::class,
            'rssFeedCollection' => RssFeedCollection::class,
            'rssFeedItem' => RssFeedItem::class,
            'postComment' => PostNote::class,
            'postNoteReaction' => PostNoteReaction::class,
            'postTemplate' => PostTemplate::class,
            'socialAccount' => SocialAccount::class,
            'subscription' => Subscription::class,
            'subscriptionItem' => SubscriptionItem::class,
            'user' => User::class,
            'wallet' => Wallet::class,
            'walletTransaction' => WalletTransaction::class,
            'webhook' => Webhook::class,
            'webhookLog' => WebhookLog::class,
            'workspace' => Workspace::class,
            'workspaceLabel' => WorkspaceLabel::class,
            'inboxCannedResponse' => InboxCannedResponse::class,
            'workspaceSignature' => WorkspaceSignature::class,
        ]);
    }

    protected function configurePostHog(): void
    {
        if (! PostHogService::isEnabled()) {
            return;
        }

        PostHog::init(config('services.posthog.api_key'), [
            'host' => config('services.posthog.host'),
        ]);
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            if ($this->app->environment('local')) {
                return Limit::none();
            }

            $user = $request->user();
            $workspaceId = $user->current_workspace_id;

            $key = $workspaceId !== null
                ? "workspace:{$workspaceId}"
                : "user:{$user->id}";

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('mcp', fn (Request $request): array => $this->mcpLimits($request));

        RateLimiter::for(
            'mcp-oauth',
            fn (Request $request): Limit => $request->isMethodCacheable()
                || IpUtils::checkIp((string) $request->ip(), [...ListChatGptEgressRanges::execute(), ...config()->array('trypost.mcp_claude_ip_ranges')])
                    ? Limit::none()
                    : Limit::perMinute(30)->by($request->ip()),
        );

        RateLimiter::for(
            'media-imports',
            fn (Request $request): Limit => Limit::perMinute((int) config('trypost.media_sources.imports_per_user_per_minute'))
                ->by("user:{$request->user()?->id}"),
        );

        RateLimiter::for(
            'google-photos-polling',
            fn (Request $request): Limit => Limit::perMinute((int) config('trypost.media_sources.google_photos.polls_per_user_per_minute'))
                ->by("user:{$request->user()?->id}"),
        );

        RateLimiter::for(
            'giphy',
            fn (Request $request): Limit => Limit::perMinute((int) config('trypost.media_sources.giphy.requests_per_user_per_minute'))
                ->by("user:{$request->user()?->id}"),
        );

        RateLimiter::for(
            'unsplash',
            fn (Request $request): Limit => Limit::perMinute((int) config('trypost.media_sources.unsplash.requests_per_user_per_minute'))
                ->by("user:{$request->user()?->id}"),
        );

        RateLimiter::for(
            'inbox-sync',
            fn (Request $request): Limit => Limit::perMinute(6)->by("channel:{$request->route()?->originalParameter('socialAccount')}"),
        );

        RateLimiter::for(
            AnalyticsRateLimits::LIMITER,
            fn (object $job): array => $job->analyticsRateLimits(),
        );

        RateLimiter::for(
            'external-post-media',
            fn (object $job): Limit => Limit::perMinute((int) config('trypost.external_posts.media_requests_per_network_per_minute'))
                ->by($job->providerRateLimitKey()),
        );

        // Signed media uploads (api.uploads.store). MCP hosts share egress IPs
        // across tenants — key by workspace_id from the signed URL, with a high
        // IP backstop so one client cannot flood every workspace.
        RateLimiter::for('signed-uploads', function (Request $request) {
            $limits = [
                Limit::perMinute((int) config('trypost.media.signed_upload_per_ip_per_minute'))
                    ->by("ip:{$request->ip()}"),
            ];

            $workspaceId = $request->query('workspace_id');

            if (filled($workspaceId)) {
                array_unshift(
                    $limits,
                    Limit::perMinute((int) config('trypost.media.signed_upload_per_workspace_per_minute'))
                        ->by("workspace:{$workspaceId}"),
                );
            }

            return $limits;
        });
    }

    /**
     * Each MCP token (one AI client, for one user, in one workspace) has its
     * own budget, so ChatGPT's and Claude's shared addresses and a busy
     * teammate never spend anyone else's. ChatGPT listing the tools before
     * sign-in carries no token and is never limited.
     *
     * @return list<Limit>
     */
    private function mcpLimits(Request $request): array
    {
        $user = $request->user();

        if (blank($user) || ! $this->app->isProduction()) {
            return [];
        }

        $token = $user->token()->oauth_access_token_id;

        return [
            Limit::perMinute(config()->integer('trypost.mcp_requests_per_minute'))->by("minute:{$token}"),
            Limit::perHour(config()->integer('trypost.mcp_requests_per_hour'))->by("hour:{$token}"),
        ];
    }

    protected function configureSocialite(): void
    {
        // Google Auth (login/signup) - separate from YouTube OAuth
        Socialite::extend('google-auth', function ($app) {
            $config = $app['config']['services.google-auth'];

            return Socialite::buildProvider(GoogleProvider::class, $config);
        });

        // Google Business — dedicated app, separate from 'google' (YouTube).
        Socialite::extend('google-business', function ($app) {
            $config = $app['config']['services.google-business'];

            return Socialite::buildProvider(GoogleProvider::class, $config)->setScopes([]);
        });

        // Instagram Business Login
        Socialite::extend('instagram', function ($app) {
            $config = $app['config']['services.instagram'];

            return Socialite::buildProvider(InstagramProvider::class, $config);
        });

        Socialite::extend('discord', function ($app) {
            $config = $app['config']['services.discord'];

            return Socialite::buildProvider(DiscordProvider::class, $config);
        });

        Event::listen(SocialiteWasCalled::class, FacebookExtendSocialite::class);
        Event::listen(SocialiteWasCalled::class, LinkedInExtendSocialite::class);
        Event::listen(SocialiteWasCalled::class, LinkedInPageExtendSocialite::class);
        Event::listen(SocialiteWasCalled::class, PinterestExtendSocialite::class);
        Event::listen(SocialiteWasCalled::class, function (SocialiteWasCalled $event): void {
            $event->extendSocialite('tiktok', TikTokProvider::class);
        });
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Disable wrapping of JSON resources
        JsonResource::withoutWrapping();
        Model::shouldBeStrict(! $this->app->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => PasswordRequirements::rule());

        // Custom email verification template
        VerifyEmail::toMailUsing(function (User $user, string $url) {
            return (new MailMessage)
                ->from(config('mail.from.address'), config('mail.from.name'))
                ->subject(__('mail.email_verification.subject'))
                ->view('mail.email-verification', [
                    'title' => __('mail.email_verification.subject'),
                    'previewText' => __('mail.email_verification.preview'),
                    'user' => $user,
                    'url' => $url,
                ]);
        });

        // Custom password reset template
        ResetPassword::toMailUsing(function (User $user, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], false));

            return (new MailMessage)
                ->from(config('mail.from.address'), config('mail.from.name'))
                ->subject(__('mail.password_reset.subject'))
                ->view('mail.password-reset', [
                    'title' => __('mail.password_reset.subject'),
                    'previewText' => __('mail.password_reset.preview'),
                    'user' => $user,
                    'url' => $url,
                ]);
        });
    }
}
