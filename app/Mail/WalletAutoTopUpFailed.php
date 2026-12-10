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

class WalletAutoTopUpFailed extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Wallet $wallet) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.wallet_auto_top_up_failed.subject', []));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-auto-top-up-failed',
            with: [
                'title' => __('mail.wallet_auto_top_up_failed.title'),
                'previewText' => __('mail.wallet_auto_top_up_failed.subject', []),
                'url' => route('app.billing.index', ['tab' => 'balance']),
                'balance' => Micros::format($this->wallet->balance_micros),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
