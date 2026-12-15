<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WalletAutoTopUpFailed extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $balanceMicros) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.wallet_auto_top_up_failed.subject'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-auto-top-up-failed',
            with: [
                'title' => __('mail.wallet_auto_top_up_failed.title'),
                'previewText' => __('mail.wallet_auto_top_up_failed.subject'),
                'url' => WalletBilling::balanceTabUrl(),
                'balance' => Micros::formatBalance($this->balanceMicros),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
