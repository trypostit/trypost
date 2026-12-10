<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Wallet\Micros;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WalletLowBalance extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $balanceMicros) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.wallet_low_balance.subject', ['balance' => Micros::format($this->balanceMicros)]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-low-balance',
            with: [
                'title' => __('mail.wallet_low_balance.title'),
                'previewText' => __('mail.wallet_low_balance.subject', ['balance' => Micros::format($this->balanceMicros)]),
                'url' => route('app.billing.index', ['tab' => 'balance']),
                'balance' => Micros::format($this->balanceMicros),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
