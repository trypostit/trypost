<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\User;
use App\Support\Mail\PostExcerpt;
use App\Support\Mail\RecipientTime;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SentMessage;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class InboxActivity extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    private const int MAX_STARS = 5;

    private const int EXCERPT_LENGTH = 280;

    /**
     * $peopleCount is the number of people counted when the email was claimed;
     * the conversation itself is read at send time.
     */
    public function __construct(
        public string $conversationId,
        public int $peopleCount,
        public User $recipient,
    ) {}

    /**
     * The conversation can be deleted (with its channel) while the email waits
     * in the queue; the email is then dropped.
     */
    public function send(mixed $mailer): ?SentMessage
    {
        if (blank($this->conversation())) {
            return null;
        }

        return parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        $conversation = $this->conversation();

        if (blank($conversation)) {
            return new Envelope(subject: __('mail.inbox_activity.title'));
        }

        return new Envelope(subject: $this->subjectLine($conversation));
    }

    private function subjectLine(InboxConversation $conversation): string
    {
        if (! $this->isReview($conversation)) {
            return trans_choice('mail.inbox_activity.subject', $this->peopleCount, [
                'count' => $this->peopleCount,
                'network' => $conversation->socialAccount->platform->label(),
            ]);
        }

        $stars = self::stars($conversation->rating);

        if (filled($stars)) {
            return __('mail.inbox_activity.review_subject_rated', ['stars' => $stars, 'channel' => $this->channelName($conversation)]);
        }

        return __('mail.inbox_activity.review_subject', ['channel' => $this->channelName($conversation)]);
    }

    public function content(): Content
    {
        $conversation = $this->conversation();

        if (blank($conversation)) {
            return new Content(htmlString: e(__('mail.inbox_activity.title')));
        }

        return new Content(
            view: 'mail.inbox-activity',
            with: [
                ...$this->details($conversation),
                'peopleCount' => $this->peopleCount,
                'stars' => self::stars($conversation->rating),
                'channel' => [
                    'platform' => $conversation->socialAccount->platform,
                    'name' => $this->channelName($conversation),
                ],
                'timezone' => RecipientTime::timezone($this->recipient),
                'url' => route('app.inbox.conversations.show', $conversation),
            ],
        );
    }

    /**
     * @return array{title: string, previewText: string, isReview: bool, reviewerName: ?string, excerpt: string, time: ?string}
     */
    private function details(InboxConversation $conversation): array
    {
        if ($this->isReview($conversation)) {
            return $this->reviewDetails($conversation);
        }

        return $this->commentDetails($conversation);
    }

    /**
     * @return array{title: string, previewText: string, isReview: bool, reviewerName: ?string, excerpt: string, time: ?string}
     */
    private function reviewDetails(InboxConversation $conversation): array
    {
        $review = $this->review($conversation);

        return [
            'title' => __('mail.inbox_activity.review_title'),
            'previewText' => __('mail.inbox_activity.review_subtitle'),
            'isReview' => true,
            'reviewerName' => $conversation->participant_name ?? $review?->author_name,
            'excerpt' => PostExcerpt::from($review?->body, self::EXCERPT_LENGTH),
            'time' => $this->recipientTime($review?->platform_created_at),
        ];
    }

    /**
     * @return array{title: string, previewText: string, isReview: bool, reviewerName: null, excerpt: string, time: ?string}
     */
    private function commentDetails(InboxConversation $conversation): array
    {
        $subject = $conversation->subject();

        return [
            'title' => __('mail.inbox_activity.title'),
            'previewText' => __('mail.inbox_activity.subtitle'),
            'isReview' => false,
            'reviewerName' => null,
            'excerpt' => PostExcerpt::from($subject['text'], self::EXCERPT_LENGTH),
            'time' => $this->recipientTime($subject['published_at']),
        ];
    }

    private function recipientTime(?CarbonInterface $at): ?string
    {
        if (blank($at)) {
            return null;
        }

        return RecipientTime::dateTime($at, $this->recipient);
    }

    public static function stars(?int $rating): string
    {
        if (blank($rating)) {
            return '';
        }

        $filled = (int) Number::clamp($rating, 1, self::MAX_STARS);
        $empty = self::MAX_STARS - $filled;

        return Str::repeat('★', $filled).Str::repeat('☆', $empty);
    }

    public function attachments(): array
    {
        return [];
    }

    private function conversation(): ?InboxConversation
    {
        return InboxConversation::query()->with('socialAccount')->has('socialAccount')->find($this->conversationId);
    }

    private function isReview(InboxConversation $conversation): bool
    {
        return $conversation->kind === ConversationKind::Review;
    }

    private function review(InboxConversation $conversation): ?InboxMessage
    {
        return $conversation->messages()
            ->where('direction', MessageDirection::Inbound->value)
            ->whereNull('parent_id')
            ->oldest('platform_created_at')
            ->first();
    }

    private function channelName(InboxConversation $conversation): string
    {
        $account = $conversation->socialAccount;

        if (filled($account->display_name)) {
            return $account->display_name;
        }

        if (filled($account->username)) {
            return $account->username;
        }

        return $account->platform->label();
    }
}
