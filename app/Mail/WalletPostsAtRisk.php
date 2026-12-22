<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Mail\RecipientTime;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SentMessage;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class WalletPostsAtRisk extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $postIds
     */
    public function __construct(public User $owner, public array $postIds, public int $costMicros, public int $balanceMicros) {}

    public function send($mailer): ?SentMessage
    {
        if (blank($this->scheduledPosts())) {
            return null;
        }

        return parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-posts-at-risk',
            with: [
                'title' => __('mail.wallet_posts_at_risk.title'),
                'previewText' => $this->subjectLine(),
                'url' => WalletBilling::balanceTabUrl(),
                'balance' => Micros::formatBalance($this->balanceMicros),
                'cost' => Micros::format($this->costMicros),
                'timezone' => RecipientTime::timezone($this->owner),
                'groups' => $this->groups(),
            ],
        );
    }

    private function subjectLine(): string
    {
        $count = $this->scheduledPosts()->count();

        return trans_choice('mail.wallet_posts_at_risk.subject', $count, ['count' => $count]);
    }

    /**
     * @return EloquentCollection<int, Post>
     */
    private function scheduledPosts(): EloquentCollection
    {
        return Post::query()
            ->with('socialAccount')
            ->whereIn('id', $this->postIds)
            ->scheduled()
            ->withLiveChannel()
            ->get();
    }

    /**
     * @return Collection<int, array{account: SocialAccount, postCount: int, times: string}>
     */
    private function groups(): Collection
    {
        return $this->scheduledPosts()
            ->groupBy('social_account_id')
            ->map(fn (Collection $group): array => [
                'account' => $group->first()->socialAccount,
                'postCount' => $group->count(),
                'times' => $group->sortBy(fn (Post $post) => $post->scheduled_at)
                    ->map(fn (Post $post): string => RecipientTime::clock($post->scheduled_at, $this->owner))
                    ->implode(', '),
            ])->values();
    }

    public function attachments(): array
    {
        return [];
    }
}
