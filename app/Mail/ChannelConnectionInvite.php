<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\ShareLink;
use App\Support\Mail\RecipientTime;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ChannelConnectionInvite extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ShareLink $shareLink,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('mail.channel_connection_invite.subject', ['workspace' => $this->shareLink->workspace->name]),
        );
    }

    public function content(): Content
    {
        $workspaceName = $this->shareLink->workspace->name;
        $sender = $this->shareLink->creator;

        return new Content(
            view: 'mail.channel-connection-invite',
            with: [
                'title' => __('mail.channel_connection_invite.title', ['workspace' => $workspaceName]),
                'previewText' => __('mail.channel_connection_invite.preview', ['workspace' => $workspaceName]),
                'workspaceName' => $workspaceName,
                'senderName' => $sender->name,
                'expiresAt' => RecipientTime::dateTime($this->shareLink->expires_at, $sender),
                'timezone' => RecipientTime::timezone($sender),
                'url' => $this->shareLink->url(),
            ],
        );
    }
}
