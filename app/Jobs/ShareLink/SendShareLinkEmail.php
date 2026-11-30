<?php

declare(strict_types=1);

namespace App\Jobs\ShareLink;

use App\Mail\ChannelConnectionInvite;
use App\Models\ShareLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendShareLinkEmail implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public ShareLink $shareLink,
        public string $email,
    ) {}

    public function handle(): void
    {
        $shareLink = $this->shareLink->fresh();

        if (! $shareLink?->isUsable()) {
            return;
        }

        Mail::to($this->email)
            ->locale($shareLink->creator->preferredLocale())
            ->send(new ChannelConnectionInvite($shareLink));
    }
}
