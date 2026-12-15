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

class WalletAutoTopUpLimitReached extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $monthTotalMicros, public int $monthlyLimitMicros, public int $amountMicros, public int $balanceMicros) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.wallet_auto_top_up_limit_reached.subject'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-auto-top-up-limit-reached',
            with: [
                'title' => __('mail.wallet_auto_top_up_limit_reached.title'),
                'previewText' => __('mail.wallet_auto_top_up_limit_reached.subject'),
                'url' => WalletBilling::balanceTabUrl(),
                'monthTotal' => Micros::format($this->monthTotalMicros),
                'monthlyLimit' => Micros::format($this->monthlyLimitMicros),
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
