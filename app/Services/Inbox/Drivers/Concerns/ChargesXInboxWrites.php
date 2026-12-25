<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\Concerns;

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\SettleWalletCharge as SettleWalletChargeAction;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Inbox\DeliveryUnconfirmedException;
use App\Exceptions\Inbox\InboxOffException;
use App\Exceptions\Social\XPublishException;
use App\Exceptions\TokenExpiredException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Services\Social\XPublisher;
use Closure;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

trait ChargesXInboxWrites
{
    /**
     * Charges the write right before it goes out and settles it like a
     * publishing write: a refusal, or a request that never left, is refunded
     * at once; no answer keeps the charge, since X may have posted it.
     *
     * @param  Closure(): Response  $send
     * @param  Closure(Response): ?string  $sentId
     *
     * @throws InboxOffException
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
    ): Response {
        if (! $account->isInboxEnabled()) {
            throw new InboxOffException('The X inbox is off for this channel.');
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
            $response = $send();
        } catch (ConnectionException $exception) {
            if ($this->neverReachedX($exception)) {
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

        return $response;
    }

    private function neverReachedX(ConnectionException $exception): bool
    {
        $previous = $exception->getPrevious();

        if (! $previous instanceof ConnectException) {
            return false;
        }

        return collect(XPublisher::NEVER_SENT_CURL_ERRORS)->containsStrict(data_get($previous->getHandlerContext(), 'errno'));
    }

    /**
     * A refusal is refunded in place, so the next send pays again; a sent or
     * unanswered write is settled by the queue (the hourly reconcile keeps a
     * write the queue missed), so a hiccup there never fails a delivered message.
     */
    private function settleInboxWrite(?WalletTransaction $charge, ChargeOutcome $outcome, ?string $xPostId = null): void
    {
        if (blank($charge)) {
            return;
        }

        if ($outcome === ChargeOutcome::Failed) {
            app(SettleWalletChargeAction::class)->execute($charge, $outcome);

            return;
        }

        rescue(fn () => SettleWalletCharge::dispatch($charge, $outcome, xPostId: $xPostId));
    }
}
