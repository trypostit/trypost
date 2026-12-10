<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Post;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Mail\RecipientTime;
use App\Support\Wallet\Micros;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class WalletPostsAtRisk extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $postIds
     */
    public function __construct(public Wallet $wallet, public array $postIds, public int $costMicros) {}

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
                'url' => route('app.billing.index', ['tab' => 'balance']),
                'balance' => Micros::format($this->wallet->balance_micros),
                'cost' => Micros::format($this->costMicros),
                'timezone' => RecipientTime::timezone($this->recipient()),
                'atRiskGroups' => $this->atRiskGroups(),
            ],
        );
    }

    private function subjectLine(): string
    {
        return trans_choice('mail.wallet_posts_at_risk.subject', count($this->postIds), ['count' => count($this->postIds)]);
    }

    /**
     * @return Collection<int, array{account: mixed, postCount: int, times: string}>
     */
    private function atRiskGroups(): Collection
    {
        $recipient = $this->recipient();

        return Post::query()
            ->with('socialAccount')
            ->whereIn('id', $this->postIds)
            ->get()
            ->groupBy('social_account_id')
            ->filter(fn (Collection $group): bool => $group->first()->socialAccount !== null)
            ->map(fn (Collection $group): array => [
                'account' => $group->first()->socialAccount,
                'postCount' => $group->count(),
                'times' => $group->sortBy(fn (Post $post) => $post->scheduled_at)
                    ->map(fn (Post $post): string => RecipientTime::clock($post->scheduled_at, $recipient))
                    ->implode(', '),
            ])->values();
    }

    private function recipient(): User
    {
        return $this->wallet->account->owner;
    }

    public function attachments(): array
    {
        return [];
    }
}
