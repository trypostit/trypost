<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\Concerns;

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\SettleWalletCharge as SettleWalletChargeAction;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Inbox\DeliveryUnconfirmedException;
use App\Exceptions\Inbox\InboxDisabledException;
use App\Exceptions\Social\XPublishException;
use App\Exceptions\TokenExpiredException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Support\Http\NeverSentRequest;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Throwable;

trait ChargesXInboxWrites
{
    private ?Closure $beforeSending = null;

    public function beforeSending(Closure $markAttempted): static
    {
        $copy = clone $this;
        $copy->beforeSending = $markAttempted;

        return $copy;
    }

    /**
     * Charges the write right before it goes out and settles it like a
     * publishing write: a refusal, or a request that never left, is refunded
     * at once; no answer keeps the charge, since X may have posted it.
     *
     * @param  Closure(): Response  $send
     * @param  Closure(Response): ?string  $sentId
     *
     * @throws InboxDisabledException
     * @throws InsufficientBalanceException
     * @throws DeliveryUnconfirmedException
     * @throws ConnectionException
     * @throws XPublishException
     * @throws TokenExpiredException
     */
    protected function chargedInboxWrite(
        SocialAccount $account,
        Operation $operation,
        Model $chargeable,
        string $idempotencyKey,
        Closure $send,
        Closure $sentId,
    ): string {
        if (! $account->isInboxEnabled()) {
            throw new InboxDisabledException('The X inbox is disabled for this channel.');
        }

        $charge = app(ChargeWallet::class)->execute(
            $account->workspace->account,
            $operation,
            1,
            $chargeable,
            $account->workspace,
            idempotencyKey: $idempotencyKey,
        );

        try {
            $this->markAttempted();
        } catch (Throwable $exception) {
            $this->settleInboxWrite($charge, ChargeOutcome::Failed);

            throw $exception;
        }

        try {
            $response = $send();
        } catch (ConnectionException $exception) {
            if (NeverSentRequest::matches($exception)) {
                $this->settleInboxWrite($charge, ChargeOutcome::Failed);

                throw $exception;
            }

            $this->settleInboxWrite($charge, ChargeOutcome::Unconfirmed);

            throw new DeliveryUnconfirmedException('X did not answer the inbox write.', previous: $exception);
        }

        if ($response->serverError() || $response->requestTimeout()) {
            $this->settleInboxWrite($charge, ChargeOutcome::Unconfirmed);

            throw new DeliveryUnconfirmedException("X answered the inbox write with {$response->status()}.");
        }

        if ($response->failed()) {
            $this->settleInboxWrite($charge, ChargeOutcome::Failed);

            throw XPublishException::fromApiResponse($response);
        }

        $id = $sentId($response);

        if (blank($id)) {
            $this->settleInboxWrite($charge, ChargeOutcome::Unconfirmed);

            throw new DeliveryUnconfirmedException('X accepted the inbox write without naming it.');
        }

        $this->settleInboxWrite($charge, ChargeOutcome::Succeeded, $id);

        return $id;
    }

    private function markAttempted(): void
    {
        if (blank($this->beforeSending)) {
            return;
        }

        ($this->beforeSending)();
    }

    /**
     * A refusal is refunded in place, so the next send pays again, or by the
     * queue when that refund fails, so the refusal still reaches the message;
     * a sent or unanswered write is settled by the queue (the hourly reconcile
     * keeps a write the queue missed), so a hiccup there never fails a
     * delivered message.
     */
    private function settleInboxWrite(?WalletTransaction $charge, ChargeOutcome $outcome, ?string $xPostId = null): void
    {
        if (blank($charge)) {
            return;
        }

        if ($outcome === ChargeOutcome::Failed) {
            rescue(
                fn () => app(SettleWalletChargeAction::class)->execute($charge, $outcome),
                fn () => rescue(fn () => SettleWalletCharge::dispatch($charge, $outcome)),
            );

            return;
        }

        rescue(fn () => SettleWalletCharge::dispatch($charge, $outcome, xPostId: $xPostId));
    }
}
