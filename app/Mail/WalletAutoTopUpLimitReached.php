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

class WalletAutoTopUpLimitReached extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Wallet $wallet) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.wallet_auto_top_up_limit_reached.subject', []));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-auto-top-up-limit-reached',
            with: [
                'title' => __('mail.wallet_auto_top_up_limit_reached.title'),
                'previewText' => __('mail.wallet_auto_top_up_limit_reached.subject', []),
                'url' => route('app.billing.index', ['tab' => 'balance']),
                'limit' => Micros::format((int) $this->wallet->auto_top_up_monthly_limit_micros),
                'balance' => Micros::format($this->wallet->balance_micros),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
