<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\InboxConversation;
use App\Models\User;
use App\Support\Mail\PostExcerpt;
use App\Support\Mail\PostPreview;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InboxCommentsActivity extends InboxActivityEmail
{
    /**
     * $peopleCount is the number of people counted when the email was claimed.
     */
    public function __construct(
        InboxConversation $conversation,
        public int $peopleCount,
        User $recipient,
    ) {
        parent::__construct($conversation, $recipient);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: trans_choice('mail.inbox_comments.subject', $this->peopleCount, [
            'count' => $this->peopleCount,
            'network' => $this->conversation->loadMissing('socialAccount')->socialAccount->platform->label(),
        ]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.inbox-comments',
            with: [
                'title' => __('mail.inbox_comments.title'),
                'previewText' => __('mail.inbox_comments.subtitle'),
                'peopleCount' => $this->peopleCount,
                'publication' => [
                    'accountName' => $this->channelName(),
                    'platform' => $this->conversation->socialAccount->platform,
                ],
                'postPreview' => $this->postPreview(),
                'publishedAt' => $this->recipientTime($this->conversation->subject()->publishedAt),
                'timezone' => $this->recipientTimezone(),
                'url' => $this->conversationUrl(),
            ],
        );
    }

    /**
     * @return array{text: string, image: ?array{url: string, alt: string, width: int}, attachment: ?string}
     */
    private function postPreview(): array
    {
        $post = $this->conversation->loadMissing('post')->post;

        if (filled($post)) {
            return PostPreview::from($post);
        }

        return [
            'text' => PostExcerpt::from($this->conversation->subject_text, self::EXCERPT_LENGTH),
            'image' => null,
            'attachment' => null,
        ];
    }
}
