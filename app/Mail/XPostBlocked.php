<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Post;
use App\Support\Mail\PostExcerpt;
use App\Support\Wallet\Micros;
use App\Support\Wallet\XPublishCost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class XPostBlocked extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    private const int EXCERPT_LENGTH = 80;

    /**
     * @param  list<string>  $postIds
     */
    public function __construct(public int $balanceMicros, public array $postIds) {}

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
                'balance' => Micros::format($this->balanceMicros),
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
                    'excerpt' => $this->excerpt($post),
                    'url' => route('app.posts.index', ['tab' => 'sent', 'post' => $post->id]),
                ])->values()->all(),
            ])->values();
    }

    private function excerpt(Post $post): string
    {
        $excerpt = PostExcerpt::from($post->content, self::EXCERPT_LENGTH);

        if (filled($excerpt)) {
            return $excerpt;
        }

        return __('mail.post_preview.no_text');
    }

    public function attachments(): array
    {
        return [];
    }
}
