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

class WalletAutoToppedUp extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Wallet $wallet, public int $amountMicros, public string $cardLast4, public int $monthTotalMicros) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.wallet_auto_topped_up.subject', ['amount' => Micros::format($this->amountMicros)]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.wallet-auto-topped-up',
            with: [
                'title' => __('mail.wallet_auto_topped_up.title'),
                'previewText' => __('mail.wallet_auto_topped_up.subject', ['amount' => Micros::format($this->amountMicros)]),
                'url' => route('app.billing.index', ['tab' => 'balance']),
                'amount' => Micros::format($this->amountMicros),
                'card' => "•••• {$this->cardLast4}",
                'balance' => Micros::format($this->wallet->balance_micros),
                'monthTotal' => Micros::format($this->monthTotalMicros),
                'monthlyLimit' => $this->monthlyLimit(),
            ],
        );
    }

    private function monthlyLimit(): ?string
    {
        if ($this->wallet->auto_top_up_monthly_limit_micros === null) {
            return null;
        }

        return Micros::format($this->wallet->auto_top_up_monthly_limit_micros);
    }

    public function attachments(): array
    {
        return [];
    }
}
