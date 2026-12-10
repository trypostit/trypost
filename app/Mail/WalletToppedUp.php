<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Wallet;
use App\Support\Wallet\Micros;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WalletToppedUp extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Wallet $wallet, public int $amountMicros) {}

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
                'url' => route('app.billing.index', ['tab' => 'balance']),
                'amount' => Micros::format($this->amountMicros),
                'balance' => Micros::format($this->wallet->balance_micros),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
