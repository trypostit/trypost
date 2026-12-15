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

class WalletToppedUp extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $amountMicros, public int $balanceMicros) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.wallet_topped_up.subject', ['amount' => Micros::format($this->amountMicros)]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-topped-up',
            with: [
                'title' => __('mail.wallet_topped_up.title'),
                'previewText' => __('mail.wallet_topped_up.subject', ['amount' => Micros::format($this->amountMicros)]),
                'url' => WalletBilling::balanceTabUrl(),
                'amount' => Micros::format($this->amountMicros),
                'balance' => Micros::formatBalance($this->balanceMicros),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
