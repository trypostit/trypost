<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\InboxConversation;
use App\Models\User;
use App\Support\Mail\RecipientTime;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\SerializesModels;

/**
 * Dropped when its conversation was deleted (with its channel, say) before
 * it went out.
 */
#[DeleteWhenMissingModels]
abstract class InboxActivityEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    protected const int EXCERPT_LENGTH = 280;

    public function __construct(
        public InboxConversation $conversation,
        public User $recipient,
    ) {}

    public function attachments(): array
    {
        return [];
    }

    protected function channelName(): string
    {
        $account = $this->conversation->loadMissing('socialAccount')->socialAccount;

        if (filled($account->display_name)) {
            return $account->display_name;
        }

        if (filled($account->username)) {
            return $account->username;
        }

        return $account->platform->label();
    }

    protected function recipientTime(?CarbonInterface $at): ?string
    {
        if (blank($at)) {
            return null;
        }

        return RecipientTime::dateTime($at, $this->recipient);
    }

    protected function recipientTimezone(): string
    {
        return RecipientTime::timezone($this->recipient);
    }

    protected function conversationUrl(): string
    {
        return route('app.inbox.conversations.show', $this->conversation);
    }
}
