<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\Inbox\MessageDirection;
use App\Models\InboxMessage;
use App\Support\Mail\PostExcerpt;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class InboxReviewActivity extends InboxActivityEmail
{
    private const int MAX_STARS = 5;

    public function envelope(): Envelope
    {
        $stars = self::stars($this->conversation->rating);

        if (filled($stars)) {
            return new Envelope(subject: __('mail.inbox_review.subject_rated', ['stars' => $stars, 'channel' => $this->channelName()]));
        }

        return new Envelope(subject: __('mail.inbox_review.subject', ['channel' => $this->channelName()]));
    }

    public function content(): Content
    {
        $review = $this->review();

        return new Content(
            view: 'mail.inbox-review',
            with: [
                'title' => __('mail.inbox_review.title'),
                'previewText' => __('mail.inbox_review.subtitle'),
                'stars' => self::stars($this->conversation->rating),
                'channel' => [
                    'platform' => $this->conversation->loadMissing('socialAccount')->socialAccount->platform,
                    'name' => $this->channelName(),
                ],
                'reviewerName' => $this->conversation->participant_name ?? $review?->author_name,
                'reviewText' => $this->reviewText($review),
                'reviewedAt' => $this->recipientTime($review?->platform_created_at),
                'timezone' => $this->recipientTimezone(),
                'url' => $this->conversationUrl(),
            ],
        );
    }

    public static function stars(?int $rating): ?string
    {
        if (blank($rating)) {
            return null;
        }

        $filled = (int) Number::clamp($rating, 1, self::MAX_STARS);

        return Str::repeat('★', $filled).Str::repeat('☆', self::MAX_STARS - $filled);
    }

    private function review(): ?InboxMessage
    {
        return $this->conversation->messages()
            ->where('direction', MessageDirection::Inbound->value)
            ->whereNull('parent_id')
            ->oldest('platform_created_at')
            ->first();
    }

    private function reviewText(?InboxMessage $review): ?string
    {
        $text = PostExcerpt::from($review?->body, self::EXCERPT_LENGTH);

        if (blank($text)) {
            return null;
        }

        return $text;
    }
}
