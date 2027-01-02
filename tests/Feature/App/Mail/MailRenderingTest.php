<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\Locale;
use App\Enums\User\TimeFormat;
use App\Mail\InboxCommentsActivity;
use App\Mail\InboxReviewActivity;
use App\Mail\PostApprovalRequested;
use App\Mail\PostApproved;
use App\Mail\PostNoteAdded;
use App\Mail\PostNoteMentioned;
use App\Mail\PostRejected;
use App\Mail\WalletAutoToppedUp;
use App\Mail\WalletAutoTopUpFailed;
use App\Mail\WalletAutoTopUpLimitReached;
use App\Mail\WalletLowBalance;
use App\Mail\WalletPostsAtRisk;
use App\Mail\WalletPostsBlocked;
use App\Mail\WalletToppedUp;
use App\Mail\WorkspaceConnectionsDisconnected;
use App\Mail\WorkspaceInvite;
use App\Models\Account;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Invite;
use App\Models\Post;
use App\Models\PostNote;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Workspace;
use App\Support\Mail\ApprovalEmailPost;
use App\Support\Mail\RecipientTime;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\DomCrawler\Crawler;

test('the shared email layout keeps the action and the appropriate footer', function (string $template, bool $hasPreferences, Locale $locale): void {
    app()->setLocale($locale->value);

    $html = view("mail.{$template}", [
        'title' => 'TryPost',
        'previewText' => 'Your TryPost update',
        'url' => 'https://example.test/email-action',
        'user' => User::factory()->make(['name' => 'Paulo']),
        'workspaceName' => 'Launch Team',
        'platformName' => 'YouTube',
        'accountName' => 'Paulo',
        'account' => SocialAccount::factory()->make(['platform' => Platform::YouTube, 'display_name' => 'Paulo']),
        'isAdmin' => false,
        'requiresApproval' => true,
    ])->render();

    $document = new Crawler($html);

    expect($document->filter('h1')->count())->toBe(1)
        ->and($document->filter('a[href="https://example.test/email-action"]')->count())->toBe(1)
        ->and($document->filter('a[href="https://www.instagram.com/trypost.it"]')->count())->toBe(1)
        ->and($document->filter('a[href="'.route('app.notifications.preferences').'"]')->count())->toBe($hasPreferences ? 1 : 0)
        ->and($document->filter('html')->attr('dir'))->toBe($locale->direction())
        ->and($document->filter('h1')->ancestors()->first()->attr('align'))->toBe($locale->direction() === 'rtl' ? 'right' : 'left')
        ->and($html)->not->toContain('<x-', 'trypost.en');
})->with([
    'notification' => ['account-disconnected', true],
    'invitation' => ['workspace-invite', false],
    'verification' => ['email-verification', false],
    'password reset' => ['password-reset', false],
])->with([Locale::English, Locale::PortugueseBrazil, Locale::Arabic]);

test('the workspace invite renders in the requested locale and names the workspace', function (): void {
    $account = Account::factory()->create(['name' => 'Acme Co']);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'name' => 'Launch Team']);
    $invite = Invite::factory()->create([
        'account_id' => $account->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$workspace->id],
        ...membershipPivot('approval'),
    ]);

    $mailable = (new WorkspaceInvite($invite))->locale(Locale::PortugueseBrazil->value);

    $mailable->assertHasSubject(__('mail.workspace_invite.subject', ['workspace' => 'Launch Team'], 'pt-BR'));
    $mailable->assertSeeInHtml(__('mail.workspace_invite.heading', [], 'pt-BR'));
    $mailable->assertSeeInHtml(__('mail.workspace_invite.expiry', [], 'pt-BR'));
    $mailable->assertSeeInHtml(__('mail.workspace_invite.intro', ['workspace' => 'Launch Team'], 'pt-BR'), false);
    $mailable->assertDontSeeInHtml('Acme Co');
    $mailable->assertSeeInHtml(__('mail.workspace_invite.roles.needs_approval', [], 'pt-BR'));
});

test('the workspace invite names the invited access', function (string $access, string $label): void {
    $invite = Invite::factory()->create(membershipPivot($access));

    $mailable = new WorkspaceInvite($invite);
    $strong = fn (string $key): string => '<strong>'.e(__("mail.workspace_invite.roles.{$key}")).'</strong>';

    $mailable->assertSeeInHtml($strong($label), false);

    collect(['admin', 'member', 'needs_approval'])
        ->reject(fn (string $key): bool => $key === $label)
        ->each(fn (string $key) => $mailable->assertDontSeeInHtml($strong($key), false));
})->with([
    'admin' => ['admin', 'admin'],
    'member' => ['member', 'member'],
    'needs approval' => ['approval', 'needs_approval'],
]);

test('the post note email renders the note, the post and its channel', function (Locale $locale): void {
    $author = User::factory()->create(['name' => 'Ana Author']);
    $workspace = Workspace::factory()->create([
        'account_id' => $author->account_id,
        'user_id' => $author->id,
        'name' => 'Acme Workspace',
    ]);
    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => Platform::LinkedIn,
        'display_name' => 'Acme Inc',
    ]);
    $post = Post::factory()->forAccount($account)->create([
        'user_id' => $author->id,
        'content' => '<p>Launch day is <strong>here</strong></p>',
    ]);
    $note = PostNote::factory()->create([
        'post_id' => $post->id,
        'user_id' => $author->id,
        'body' => 'Can we swap the image?',
    ]);

    $mailable = (new PostNoteAdded($note, $author))->locale($locale->value);

    $mailable->assertHasSubject(__('mail.post_note_added.subject', ['author' => 'Ana Author'], $locale->value));
    $mailable->assertSeeInHtml(__('mail.post_note_added.heading', [], $locale->value));
    $mailable->assertSeeInHtml(e(__('mail.post_note_added.body', ['author' => 'Ana Author', 'workspace' => 'Acme Workspace'], $locale->value)), false);
    $mailable->assertSeeInHtml(__('mail.post_note_added.button', [], $locale->value));
    $mailable->assertSeeInHtml('Can we swap the image?');
    $mailable->assertSeeInHtml('Launch day is here');
    $mailable->assertSeeInHtml('LinkedIn');
    $mailable->assertSeeInHtml(asset('images/accounts/linkedin.png'));
    $mailable->assertSeeInHtml(route('app.posts.edit', ['post' => $post, 'comment' => $note->id]), false);
})->with([Locale::English, Locale::PortugueseBrazil]);

test('the mention email renders the note with its mentions as names', function (Locale $locale): void {
    $author = User::factory()->create(['name' => 'Ana Author']);
    $mentioned = User::factory()->create(['name' => 'Bia Lima']);
    $workspace = Workspace::factory()->create(['account_id' => $author->account_id, 'user_id' => $author->id, 'name' => 'Acme Workspace']);
    $post = Post::factory()->create(['workspace_id' => $workspace->id, 'user_id' => $author->id]);
    $note = PostNote::factory()->create([
        'post_id' => $post->id,
        'user_id' => $author->id,
        'body' => "@[user:{$mentioned->id}] can you check?",
    ]);
    $note->mentions()->attach($mentioned);

    $mailable = (new PostNoteMentioned($note, $author))->locale($locale->value);

    $mailable->assertHasSubject(__('mail.post_note_mentioned.subject', ['author' => 'Ana Author'], $locale->value));
    $mailable->assertSeeInHtml(__('mail.post_note_mentioned.heading', [], $locale->value));
    $mailable->assertSeeInHtml(e(__('mail.post_note_mentioned.body', ['author' => 'Ana Author', 'workspace' => 'Acme Workspace'], $locale->value)), false);
    $mailable->assertSeeInHtml('@Bia Lima can you check?');
    $mailable->assertDontSeeInHtml("user:{$mentioned->id}", false);
    $mailable->assertSeeInHtml(route('app.posts.edit', ['post' => $post, 'comment' => $note->id]), false);
})->with([Locale::English, Locale::PortugueseBrazil]);

test('the post note email shows mentions as names', function (): void {
    $author = User::factory()->create();
    $mentioned = User::factory()->create(['name' => 'Bia Lima']);
    $post = Post::factory()->create(['user_id' => $author->id]);
    $note = PostNote::factory()->create([
        'post_id' => $post->id,
        'user_id' => $author->id,
        'body' => "Ask @[user:{$mentioned->id}] first",
    ]);
    $note->mentions()->attach($mentioned);

    (new PostNoteAdded($note, $author))
        ->assertSeeInHtml('Ask @Bia Lima first')
        ->assertDontSeeInHtml("user:{$mentioned->id}", false);
});

test('the mention email names everyone in the recipient\'s language', function (Locale $locale, string $word): void {
    $author = User::factory()->create();
    $post = Post::factory()->create(['user_id' => $author->id]);
    $note = PostNote::factory()->create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => '@[everyone] please review']);

    (new PostNoteMentioned($note, $author))->locale($locale->value)
        ->assertSeeInHtml("@{$word} please review")
        ->assertDontSeeInHtml('@[everyone]', false);
})->with([
    [Locale::English, 'all'],
    [Locale::PortugueseBrazil, 'todos'],
]);

test('a mention of someone no longer there reads as unknown in the email', function (): void {
    $author = User::factory()->create();
    $gone = User::factory()->create();
    $post = Post::factory()->create(['user_id' => $author->id]);
    $note = PostNote::factory()->create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => "Ask @[user:{$gone->id}] first"]);
    $note->mentions()->attach($gone);

    $gone->delete();

    $unknown = __('mail.post_note_added.mention_unknown');

    (new PostNoteAdded($note->fresh(), $author))
        ->assertSeeInHtml("Ask @{$unknown} first")
        ->assertDontSeeInHtml("user:{$gone->id}", false);
});

test('the post note email falls back when the post has no text and no channel', function (): void {
    $author = User::factory()->create();
    $post = Post::factory()->create(['user_id' => $author->id, 'content' => '']);
    $note = PostNote::factory()->create(['post_id' => $post->id, 'user_id' => $author->id]);

    (new PostNoteAdded($note, $author))
        ->assertSeeInHtml(__('mail.post_note_added.post_without_text'))
        ->assertDontSeeInHtml('images/accounts/', false);
});

test('the disconnected-connections digest renders every account and reason', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
        'name' => 'Acme Workspace',
    ]);

    $accounts = collect([Platform::LinkedIn, Platform::X])->map(
        fn (Platform $platform) => SocialAccount::factory()->create([
            'workspace_id' => $workspace->id,
            'platform' => $platform,
        ]),
    );

    $mailable = (new WorkspaceConnectionsDisconnected($workspace, $accounts))
        ->locale(Locale::German->value);

    $mailable->assertHasSubject(trans_choice(
        'mail.workspace_connections_disconnected.subject',
        2,
        ['count' => 2, 'workspace' => 'Acme Workspace'],
        'de',
    ));

    $mailable->assertSeeInHtml(__('mail.workspace_connections_disconnected.heading', [], 'de'));
    $mailable->assertSeeInHtml(__('mail.workspace_connections_disconnected.reason_revoked', [], 'de'));
    $mailable->assertSeeInHtml('Acme Workspace');

    foreach ($accounts as $account) {
        $mailable->assertSeeInHtml($account->platform->label());
        $mailable->assertSeeInHtml($account->accountDisplayName());
        $mailable->assertSeeInHtml(asset('images/accounts/'.$account->platform->network().'.png'));
    }
});

function sentNotificationHtml(User $user, BaseNotification $notification): string
{
    Mail::mailer()->getSymfonyTransport()->messages()->take(0);

    $user->notify($notification);

    $message = Mail::mailer()->getSymfonyTransport()->messages()->last();

    return (string) $message->getOriginalMessage()->getHtmlBody();
}

test('the verification email is sent in the user locale', function (): void {
    $user = User::factory()->create(['locale' => Locale::Spanish]);

    expect(sentNotificationHtml($user, new VerifyEmail))
        ->toContain(__('mail.email_verification.body', [], 'es'))
        ->toContain(__('mail.email_verification.button', [], 'es'))
        ->toContain(__('mail.layout.team', [], 'es'))
        ->not->toContain(__('mail.email_verification.body', [], 'en'));
});

test('the password reset email is sent in the user locale', function (): void {
    $user = User::factory()->create(['locale' => Locale::Japanese]);

    expect(sentNotificationHtml($user, new ResetPassword('token-123')))
        ->toContain(__('mail.password_reset.body', [], 'ja'))
        ->toContain(__('mail.password_reset.expiry', [], 'ja'))
        ->not->toContain(__('mail.password_reset.body', [], 'en'));
});

test('the approval request email renders who asked, the channel, the excerpt and the queue slot', function (Locale $locale): void {
    $requester = User::factory()->create(['name' => 'Rita Requester', 'email' => 'rita@example.com']);
    $approver = User::factory()->create(['account_id' => $requester->account_id, 'timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['account_id' => $requester->account_id, 'user_id' => $requester->id, 'name' => 'Acme Workspace']);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::LinkedIn, 'display_name' => 'Acme Inc']);
    $post = Post::factory()->forAccount($account)->pendingApproval()->create([
        'user_id' => $requester->id,
        'content' => '<p>Big <strong>launch</strong> tomorrow</p>',
        'schedule_mode' => ScheduleMode::Queue,
        'scheduled_at' => null,
    ]);

    $mailable = (new PostApprovalRequested($post->id, $requester, $approver))->locale($locale->value);

    $mailable->assertHasSubject(__('mail.post_approval_requested.subject', ['name' => 'Rita Requester'], $locale->value));
    $mailable->assertSeeInHtml(__('mail.post_approval_requested.heading', [], $locale->value));
    $mailable->assertSeeInHtml(e(__('mail.post_approval_requested.body', ['name' => 'Rita Requester', 'email' => 'rita@example.com', 'workspace' => 'Acme Workspace'], $locale->value)), false);
    $mailable->assertSeeInHtml(__('mail.post_approval_requested.next_queue_slot', [], $locale->value));
    $mailable->assertSeeInHtml(__('mail.post_approval_requested.button', [], $locale->value));
    $mailable->assertSeeInHtml('Big launch tomorrow');
    $mailable->assertSeeInHtml('LinkedIn');
    $mailable->assertSeeInHtml(asset('images/accounts/linkedin.png'));
    $mailable->assertSeeInHtml(route('app.posts.index', ['tab' => 'approvals']), false);
})->with([Locale::English, Locale::PortugueseBrazil]);

test('the approved and rejected emails render the approver, the channel and their button', function (Locale $locale): void {
    $author = User::factory()->create(['timezone' => 'UTC']);
    $approver = User::factory()->create(['account_id' => $author->account_id, 'name' => 'Ada Approver']);
    $workspace = Workspace::factory()->create(['account_id' => $author->account_id, 'user_id' => $author->id, 'name' => 'Acme Workspace']);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::LinkedIn, 'display_name' => 'Acme Inc']);
    $post = Post::factory()->forAccount($account)->create([
        'user_id' => $author->id,
        'status' => PostStatus::Scheduled,
        'scheduled_at' => CarbonImmutable::parse('2026-10-07 15:00', 'UTC'),
    ]);

    $approved = (new PostApproved($post->id, $approver, $author))->locale($locale->value);

    $approved->assertHasSubject(__('mail.post_approved.subject', ['name' => 'Ada Approver'], $locale->value));
    $approved->assertSeeInHtml(__('mail.post_approved.heading', [], $locale->value));
    $approved->assertSeeInHtml(e(__('mail.post_approved.body', ['name' => 'Ada Approver', 'workspace' => 'Acme Workspace'], $locale->value)), false);
    $approved->assertSeeInHtml(__('mail.post_approved.goes_out', [], $locale->value));
    $approved->assertSeeInHtml('(UTC)');
    $approved->assertSeeInHtml('LinkedIn');
    $approved->assertSeeInHtml(route('app.posts.index', ['tab' => 'queue']), false);

    $rejected = (new PostRejected($post->id, $approver))->locale($locale->value);

    $rejected->assertSeeInHtml(asset('images/accounts/linkedin.png'));
    $approved->assertSeeInHtml(asset('images/accounts/linkedin.png'));

    $rejected->assertHasSubject(__('mail.post_rejected.subject', ['name' => 'Ada Approver'], $locale->value));
    $rejected->assertSeeInHtml(e(__('mail.post_rejected.body', ['name' => 'Ada Approver', 'workspace' => 'Acme Workspace'], $locale->value)), false);
    $rejected->assertSeeInHtml(__('mail.post_rejected.button', [], $locale->value));
    $rejected->assertSeeInHtml(route('app.posts.index', ['tab' => 'drafts']), false);
})->with([Locale::English, Locale::PortugueseBrazil]);

/**
 * @param  array<string, mixed>  $attributes
 */
function approvalEmailPost(Workspace $workspace, User $author, Platform $platform, string $displayName, array $attributes = []): Post
{
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => $platform, 'display_name' => $displayName]);

    return Post::factory()->forAccount($account)->create([
        'user_id' => $author->id,
        ...$attributes,
    ]);
}

function approvalEmailTimeLabel(CarbonImmutable $at, User $recipient, Locale $locale): string
{
    $previous = app()->getLocale();
    app()->setLocale($locale->value);
    $label = (string) ApprovalEmailPost::time($at, $recipient);
    app()->setLocale($previous);

    return $label;
}

test('the approval request email keeps the paragraph breaks of the post', function (): void {
    $requester = User::factory()->create();
    $approver = User::factory()->create(['account_id' => $requester->account_id]);
    $workspace = Workspace::factory()->create(['account_id' => $requester->account_id, 'user_id' => $requester->id]);
    $post = approvalEmailPost($workspace, $requester, Platform::LinkedIn, 'Acme Inc', [
        'status' => PostStatus::PendingApproval,
        'content' => '<p>First paragraph</p><p>Second <strong>paragraph</strong><br>and a line</p>',
    ]);

    $html = (new PostApprovalRequested($post->id, $requester, $approver))->render();

    expect($html)->toContain("First paragraph\nSecond paragraph\nand a line");
});

test('the post note email keeps the paragraph breaks of the post', function (): void {
    $author = User::factory()->create();
    $post = Post::factory()->create(['user_id' => $author->id, 'content' => '<p>Tom &amp; Jerry</p><p>are back</p>']);
    $note = PostNote::factory()->create(['post_id' => $post->id, 'user_id' => $author->id]);

    $html = (new PostNoteAdded($note, $author))->render();

    expect($html)->toContain("Tom &amp; Jerry\nare back");
});

test('a queue request holding its slot shows that time, not the next queue slot', function (Locale $locale): void {
    $requester = User::factory()->create();
    $approver = User::factory()->create(['account_id' => $requester->account_id, 'timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['account_id' => $requester->account_id, 'user_id' => $requester->id]);
    $at = CarbonImmutable::parse('2026-10-06 09:00', 'UTC');
    $post = approvalEmailPost($workspace, $requester, Platform::LinkedIn, 'Acme Inc', [
        'status' => PostStatus::PendingApproval,
        'schedule_mode' => ScheduleMode::Queue,
        'scheduled_at' => $at,
    ]);

    $mailable = (new PostApprovalRequested($post->id, $requester, $approver))->locale($locale->value);

    $mailable->assertSeeInHtml(approvalEmailTimeLabel($at, $approver, $locale))
        ->assertDontSeeInHtml(__('mail.post_approval_requested.next_queue_slot', [], $locale->value));
})->with([Locale::English, Locale::PortugueseBrazil]);

test('a publish now request says it goes out as soon as it is approved', function (Locale $locale): void {
    $requester = User::factory()->create();
    $approver = User::factory()->create(['account_id' => $requester->account_id]);
    $workspace = Workspace::factory()->create(['account_id' => $requester->account_id, 'user_id' => $requester->id]);
    $post = approvalEmailPost($workspace, $requester, Platform::LinkedIn, 'Acme Inc', [
        'status' => PostStatus::PendingApproval,
        'schedule_mode' => ScheduleMode::Custom,
        'scheduled_at' => null,
    ]);

    $mailable = (new PostApprovalRequested($post->id, $requester, $approver))->locale($locale->value);

    $mailable->assertSeeInHtml(__('mail.post_approval_requested.as_soon_as_approved', [], $locale->value))
        ->assertDontSeeInHtml(__('mail.post_approval_requested.next_queue_slot', [], $locale->value));
})->with([Locale::English, Locale::PortugueseBrazil]);

test('the approved email shows its channel and when its post goes out', function (Locale $locale): void {
    $author = User::factory()->create(['timezone' => 'UTC']);
    $approver = User::factory()->create(['account_id' => $author->account_id]);
    $workspace = Workspace::factory()->create(['account_id' => $author->account_id, 'user_id' => $author->id]);
    $at = CarbonImmutable::parse('2026-10-07 09:00', 'UTC');
    $scheduled = approvalEmailPost($workspace, $author, Platform::LinkedIn, 'Acme Inc', ['status' => PostStatus::Scheduled, 'scheduled_at' => $at]);
    $publishing = approvalEmailPost($workspace, $author, Platform::Mastodon, 'acmetoot', ['status' => PostStatus::Publishing, 'scheduled_at' => null]);

    (new PostApproved($scheduled->id, $approver, $author))->locale($locale->value)
        ->assertSeeInOrderInHtml([$scheduled->display_name, approvalEmailTimeLabel($at, $author, $locale)])
        ->assertDontSeeInHtml(__('mail.post_approved.publishing_now', [], $locale->value));

    (new PostApproved($publishing->id, $approver, $author))->locale($locale->value)
        ->assertSeeInOrderInHtml([$publishing->display_name, __('mail.post_approved.publishing_now', [], $locale->value)]);
})->with([Locale::English, Locale::PortugueseBrazil, Locale::French]);

test('approval emails show the time in the recipient zone and clock', function (TimeFormat $format, Locale $locale, string $expected): void {
    $author = User::factory()->create(['timezone' => 'America/Sao_Paulo', 'time_format' => $format]);
    $approver = User::factory()->create(['account_id' => $author->account_id]);
    $workspace = Workspace::factory()->create(['account_id' => $author->account_id, 'user_id' => $author->id]);
    $post = approvalEmailPost($workspace, $author, Platform::LinkedIn, 'Acme Inc', [
        'status' => PostStatus::Scheduled,
        'scheduled_at' => CarbonImmutable::parse('2026-10-07 15:00', 'UTC'),
    ]);

    $html = (new PostApproved($post->id, $approver, $author))->locale($locale->value)->render();

    expect($html)->toContain($expected);
})->with([
    'english 12-hour' => [TimeFormat::TwelveHour, Locale::English, 'October 7, 2026 12:00 PM (America/Sao_Paulo)'],
    'english 24-hour' => [TimeFormat::TwentyFourHour, Locale::English, 'October 7, 2026 12:00 (America/Sao_Paulo)'],
    'german 24-hour' => [TimeFormat::TwentyFourHour, Locale::German, '7. Oktober 2026 12:00 (America/Sao_Paulo)'],
]);

test('approval emails name the canonical zone of a legacy alias', function (): void {
    $author = User::factory()->create(['timezone' => 'Asia/Calcutta', 'time_format' => TimeFormat::TwentyFourHour]);
    $approver = User::factory()->create(['account_id' => $author->account_id]);
    $workspace = Workspace::factory()->create(['account_id' => $author->account_id, 'user_id' => $author->id]);
    $post = approvalEmailPost($workspace, $author, Platform::LinkedIn, 'Acme Inc', [
        'status' => PostStatus::Scheduled,
        'scheduled_at' => CarbonImmutable::parse('2026-10-07 15:00', 'UTC'),
    ]);

    expect((new PostApproved($post->id, $approver, $author))->render())->toContain('October 7, 2026 20:30 (Asia/Kolkata)');
});

test('approval emails name the canonical zone of an alias missing from PHP\'s list', function (): void {
    $author = User::factory()->create(['timezone' => 'Canada/East-Saskatchewan', 'time_format' => TimeFormat::TwentyFourHour]);
    $approver = User::factory()->create(['account_id' => $author->account_id]);
    $workspace = Workspace::factory()->create(['account_id' => $author->account_id, 'user_id' => $author->id]);
    $post = approvalEmailPost($workspace, $author, Platform::LinkedIn, 'Acme Inc', [
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now('UTC')->addDay()->setTime(15, 0),
    ]);

    expect((new PostApproved($post->id, $approver, $author))->render())->toContain('09:00 (America/Regina)');
});

test('the email layout carries the recipient locale and direction', function (Locale $locale, string $direction): void {
    $account = Account::factory()->create(['name' => 'Acme Co']);
    $invite = Invite::factory()->create([
        'account_id' => $account->id,
        'email' => 'invitee@example.com',
        ...membershipPivot('approval'),
    ]);

    $mailable = (new WorkspaceInvite($invite))->locale($locale->value);

    $mailable->assertSeeInHtml("<html lang=\"{$locale->value}\" dir=\"{$direction}\"", false);
})->with([
    'arabic' => [Locale::Arabic, 'rtl'],
    'portuguese' => [Locale::PortugueseBrazil, 'ltr'],
]);

test('approval emails show one channel card and escape its name', function (): void {
    $author = User::factory()->create(['timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['account_id' => $author->account_id, 'user_id' => $author->id]);
    $post = approvalEmailPost($workspace, $author, Platform::Instagram, 'Studio <Team>');

    $html = (new PostRejected($post->id, $author))->render();
    $document = new Crawler($html);

    expect($document->filter('img[src="'.asset('images/accounts/instagram.png').'"]')->count())->toBe(1)
        ->and($html)->toContain('Studio &lt;Team&gt;')
        ->not->toContain('Studio <Team>');
});

function inboxActivityConversation(array $attributes = [], array $account = []): InboxConversation
{
    $channel = SocialAccount::factory()->bluesky()->create(['display_name' => 'Acme Studio', ...$account]);

    return InboxConversation::factory()->create([
        'social_account_id' => $channel->id,
        'subject_text' => 'Launch day is here',
        'subject_published_at' => inboxTime('15:00', -9),
        ...$attributes,
    ]);
}

test('the comments email renders the count, the post card, the time and the link', function (Locale $locale): void {
    $recipient = User::factory()->create(['timezone' => 'America/Sao_Paulo', 'time_format' => TimeFormat::TwelveHour]);
    $conversation = inboxActivityConversation();

    $previousLocale = app()->getLocale();
    app()->setLocale($locale->value);
    $time = RecipientTime::dateTime(inboxTime('15:00', -9), $recipient);
    app()->setLocale($previousLocale);

    $mailable = (new InboxCommentsActivity($conversation, 3, $recipient))->locale($locale->value);

    $mailable->assertHasSubject(trans_choice('mail.inbox_comments.subject', 3, ['count' => 3, 'network' => 'Bluesky'], $locale->value));
    $mailable->assertSeeInHtml(e(trans_choice('mail.inbox_comments.heading', 3, ['count' => 3], $locale->value)), false);
    $mailable->assertSeeInHtml(e(__('mail.inbox_comments.subtitle', [], $locale->value)), false);
    $mailable->assertSeeInHtml('Launch day is here');
    $mailable->assertSeeInHtml('Acme Studio');
    $mailable->assertSeeInHtml(asset('images/accounts/bluesky.png'));
    $mailable->assertSeeInHtml(e(__('mail.inbox_comments.published_at', ['time' => $time, 'timezone' => 'America/Sao_Paulo'], $locale->value)), false);
    $mailable->assertSeeInHtml(e(__('mail.inbox_comments.button', [], $locale->value)), false);
    $mailable->assertSeeInHtml(route('app.inbox.conversations.show', $conversation), false);
    $mailable->assertSeeInHtml(route('app.notifications.preferences'), false);
})->with([Locale::English, Locale::PortugueseBrazil, Locale::Arabic]);

test('the comments email shows the time on the recipient clock', function (): void {
    $recipient = User::factory()->create(['timezone' => 'America/Sao_Paulo', 'time_format' => TimeFormat::TwelveHour]);

    $day = inboxDay(-9)->format('F j, Y');

    expect((new InboxCommentsActivity(inboxActivityConversation(), 1, $recipient))->render())
        ->toContain("{$day} 12:00 PM (America/Sao_Paulo)");
});

test('the comments email falls back when the post has no text', function (): void {
    $recipient = User::factory()->create();

    (new InboxCommentsActivity(inboxActivityConversation(['subject_text' => null]), 1, $recipient))
        ->assertSeeInHtml(__('mail.post_preview.no_text'));
});

test('the review email shows the stars, the reviewer and the review', function (): void {
    $recipient = User::factory()->create(['timezone' => 'UTC', 'time_format' => TimeFormat::TwentyFourHour]);
    $conversation = inboxActivityConversation(
        ['kind' => ConversationKind::Review, 'rating' => 4, 'participant_name' => 'Maria Souza', 'subject_text' => null, 'subject_published_at' => null],
        ['platform' => Platform::GoogleBusiness, 'display_name' => 'Acme Bakery'],
    );
    InboxMessage::factory()->for($conversation, 'conversation')->create([
        'author_name' => 'Maria Souza',
        'body' => 'Best croissants in town',
        'platform_created_at' => inboxTime('15:00', -9),
    ]);

    $mailable = new InboxReviewActivity($conversation, $recipient);

    $mailable->assertHasSubject(__('mail.inbox_review.subject_rated', ['stars' => '★★★★☆', 'channel' => 'Acme Bakery']));
    $mailable->assertSeeInHtml(__('mail.inbox_review.heading_rated', ['stars' => '★★★★☆']));
    $mailable->assertSeeInHtml('Maria Souza');
    $mailable->assertSeeInHtml('Best croissants in town');
    $mailable->assertSeeInHtml(asset('images/accounts/google_business.png'));
    $mailable->assertSeeInHtml(__('mail.inbox_review.button'));
    $day = inboxDay(-9)->format('F j, Y');
    $mailable->assertSeeInHtml("{$day} 15:00 (UTC)");
});

test('a review without a rating has no stars', function (): void {
    $recipient = User::factory()->create();
    $conversation = inboxActivityConversation(['kind' => ConversationKind::Review, 'rating' => null], ['display_name' => 'Acme Bakery']);

    (new InboxReviewActivity($conversation, $recipient))
        ->assertHasSubject(__('mail.inbox_review.subject', ['channel' => 'Acme Bakery']))
        ->assertDontSeeInHtml('★');
});

test('a review without a rating, text or reviewer says so and names no one', function (): void {
    $recipient = User::factory()->create();
    $conversation = inboxActivityConversation(
        ['kind' => ConversationKind::Review, 'rating' => null, 'participant_name' => null, 'subject_text' => null],
        ['platform' => Platform::GoogleBusiness, 'display_name' => 'Acme Bakery'],
    );
    InboxMessage::factory()->for($conversation, 'conversation')->create(['author_name' => null, 'body' => null]);

    (new InboxReviewActivity($conversation, $recipient))
        ->assertSeeInHtml(__('mail.inbox_review.heading'))
        ->assertSeeInHtml(__('mail.inbox_review.without_text'))
        ->assertDontSeeInHtml(__('mail.post_preview.no_text'))
        ->assertDontSeeInHtml('margin: 20px 0 0;', false);
});

test('a channel named like its network shows the network once', function (): void {
    $recipient = User::factory()->create();
    $conversation = inboxActivityConversation(account: ['display_name' => null, 'username' => null]);

    expect(substr_count((new InboxCommentsActivity($conversation, 1, $recipient))->render(), '>Bluesky</p>'))->toBe(1);
});

test('stars are clamped to one to five', function (?int $rating, ?string $stars): void {
    expect(InboxReviewActivity::stars($rating))->toBe($stars);
})->with([
    'none' => [null, null],
    'one' => [1, '★☆☆☆☆'],
    'four' => [4, '★★★★☆'],
    'above five' => [9, '★★★★★'],
]);

test('the comments email escapes the channel name and the post text', function (): void {
    $recipient = User::factory()->create();
    $html = (new InboxCommentsActivity(inboxActivityConversation(['subject_text' => 'Use <b>bold</b>'], ['display_name' => 'Studio <Team>']), 2, $recipient))->render();

    expect($html)->toContain('Studio &lt;Team&gt;')->not->toContain('Studio <Team>');
});

test('the activity heading pluralises in every locale', function (Locale $locale): void {
    foreach ([0, 1, 2, 5, 21] as $count) {
        $heading = trans_choice('mail.inbox_comments.heading', $count, ['count' => $count], $locale->value);
        $subject = trans_choice('mail.inbox_comments.subject', $count, ['count' => $count, 'network' => 'Bluesky'], $locale->value);

        expect($heading)->not->toStartWith(' ')->not->toContain('mail.inbox_comments')->not->toContain('|')
            ->and($subject)->not->toStartWith(' ')->toContain('Bluesky')->not->toContain('|');
    }
})->with(Locale::cases());

test('the arabic activity heading uses the singular accusative from eleven people', function (): void {
    foreach (['heading' => [], 'subject' => ['network' => 'Bluesky']] as $key => $replace) {
        $line = fn (int $count): string => trans_choice("mail.inbox_comments.{$key}", $count, ['count' => $count, ...$replace], 'ar');

        expect($line(1))->toContain('شخص واحد')
            ->and($line(3))->toContain('3 أشخاص')
            ->and($line(10))->toContain('10 أشخاص')
            ->and($line(11))->toContain('11 شخصًا')
            ->and($line(250))->toContain('250 شخصًا')
            ->and($line(0))->toContain('0 أشخاص');
    }
});

/**
 * @return Collection<int, Mailable>
 */
function walletMailables(): Collection
{
    $owner = User::factory()->create();
    $wallet = Wallet::factory()->create(['account_id' => $owner->account_id, 'balance_micros' => 1_000_000, 'auto_top_up_monthly_limit_micros' => 400_000_000]);
    $post = Post::factory()->x()->scheduled()->create(['workspace_id' => Workspace::factory()->create(['user_id' => $owner->id])->id]);

    return collect([
        new WalletToppedUp(25_000_000, 26_000_000),
        new WalletAutoToppedUp(25_000_000, '4242', 300_000_000, 26_000_000, 400_000_000),
        new WalletAutoTopUpFailed($wallet->balance_micros),
        new WalletAutoTopUpLimitReached(390_000_000, 400_000_000, 25_000_000, $wallet->balance_micros),
        new WalletLowBalance($wallet->balance_micros),
        new WalletPostsAtRisk($wallet->account->owner, [$post->id], 400_000, $wallet->balance_micros),
        new WalletPostsBlocked($wallet->balance_micros, 15_000, [$post->id]),
    ]);
}

test('every wallet email renders without a missing translation key in every locale', function (Locale $locale): void {
    walletMailables()->each(fn (Mailable $mailable) => expect($mailable->locale($locale->value)->render())
        ->not->toContain('mail.wallet_', ':amount', ':balance', ':count', ':total', ':limit'));
})->with(Locale::cases());

test('every wallet email links to the balance tab of the billing page', function (): void {
    $balanceTab = e(route('app.billing.index', ['tab' => 'balance']));

    walletMailables()->each(fn (Mailable $mailable) => expect($mailable->render())->toContain("href=\"{$balanceTab}\""));
});

test('the review email names the channel by its handle, else by its network', function (array $account, string $channel): void {
    $recipient = User::factory()->create();
    $conversation = inboxActivityConversation(['kind' => ConversationKind::Review, 'rating' => null], ['platform' => Platform::GoogleBusiness, ...$account]);

    (new InboxReviewActivity($conversation, $recipient))
        ->assertHasSubject(__('mail.inbox_review.subject', ['channel' => $channel]));
})->with([
    'handle' => [['display_name' => null, 'username' => 'acmebakery'], 'acmebakery'],
    'network' => [['display_name' => null, 'username' => null], 'Google Business'],
]);

test('a review whose message is gone still renders with the reviewer and no time', function (): void {
    $recipient = User::factory()->create();
    $conversation = inboxActivityConversation(
        ['kind' => ConversationKind::Review, 'rating' => 5, 'participant_name' => 'Maria Souza', 'subject_text' => null, 'subject_published_at' => null],
        ['platform' => Platform::GoogleBusiness, 'display_name' => 'Acme Bakery'],
    );

    $html = (new InboxReviewActivity($conversation, $recipient))->render();

    expect($html)->toContain('Maria Souza')
        ->toContain(e(__('mail.inbox_review.heading_rated', ['stars' => '★★★★★'])))
        ->not->toContain('mail.inbox_review');
});
