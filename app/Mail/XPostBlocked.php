<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Post;
use App\Models\Wallet;
use App\Support\Wallet\Micros;
use App\Support\Wallet\XPublishCost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class XPostBlocked extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    private const int EXCERPT_LENGTH = 80;

    /**
     * @param  list<string>  $postIds
     */
    public function __construct(public Wallet $wallet, public array $postIds) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        $posts = $this->posts();

        return new Content(
            view: 'mail.x-post-blocked',
            with: [
                'title' => __('mail.x_post_blocked.title'),
                'previewText' => $this->subjectLine(),
                'url' => route('app.billing.index', ['tab' => 'balance']),
                'count' => count($this->postIds),
                'balance' => Micros::format($this->wallet->balance_micros),
                'cost' => Micros::format((int) $posts->sum(fn (Post $post): int => XPublishCost::remainingMicros($post))),
                'blockedGroups' => $this->blockedGroups($posts),
            ],
        );
    }

    private function subjectLine(): string
    {
        return trans_choice('mail.x_post_blocked.subject', count($this->postIds), ['count' => count($this->postIds)]);
    }

    /**
     * @return Collection<int, Post>
     */
    private function posts(): Collection
    {
        return Post::query()
            ->with(['socialAccount', 'workspace.account'])
            ->whereIn('id', $this->postIds)
            ->get();
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, array{account: mixed, posts: list<array{excerpt: string, url: string}>}>
     */
    private function blockedGroups(Collection $posts): Collection
    {
        return $posts->groupBy('social_account_id')
            ->filter(fn (Collection $group): bool => filled($group->first()->socialAccount))
            ->map(fn (Collection $group): array => [
                'account' => $group->first()->socialAccount,
                'posts' => $group->map(fn (Post $post): array => [
                    'excerpt' => Str::of((string) $post->content)->stripTags()->trim()->limit(self::EXCERPT_LENGTH)->toString(),
                    'url' => route('app.posts.index', ['tab' => 'sent', 'post' => $post->id]),
                ])->values()->all(),
            ])->values();
    }

    public function attachments(): array
    {
        return [];
    }
}
