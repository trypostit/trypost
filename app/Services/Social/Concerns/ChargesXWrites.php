<?php

declare(strict_types=1);

namespace App\Services\Social\Concerns;

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\PriceUnpaidXPost;
use App\Actions\Wallet\SettleWalletCharge as SettleWalletChargeAction;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\WalletTransaction;
use App\Support\Social\PublishCheckpoint;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\XPublishCost;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;

/**
 * Runs inside the publisher of `$this->post`, which `XPublisher::publish()` sets.
 */
trait ChargesXWrites
{
    private const array NEVER_SENT_CURL_ERRORS = [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT];

    private ?string $reusableCreateKey = null;

    private function startChargingWrites(): void
    {
        $this->reusableCreateKey = PublishCheckpoint::xConfirmedMissingCreateKey($this->post->error_context);

        if (! WalletBilling::isEnabled()) {
            return;
        }

        app(ChargeWallet::class)->assertCovers($this->post->workspace->account, app(PriceUnpaidXPost::class)->execute($this->post), Operation::XPostCreate);
    }

    /** The marker is written under the charge's lock, so a create nobody paid for never waits for a check on X. */
    private function chargeCreate(string $text, int $segment, string $hash, ?string $parentId): ?WalletTransaction
    {
        $key = ChargeKey::forXCreate($this->post, $segment, $hash, $parentId);

        return app(ChargeWallet::class)->execute(
            $this->post->workspace->account,
            XPublishCost::segmentOperation($text),
            1,
            $this->post,
            $this->post->workspace,
            idempotencyKey: $key,
            reusesUnrefundedCharge: $key === $this->reusableCreateKey,
            segment: $segment,
            whileLocked: fn () => $this->post->writeErrorContext([PublishCheckpoint::X_CREATE_PENDING => ['segment' => $segment, 'hash' => $hash, 'key' => $key]]),
        );
    }

    private function chargeAltText(int $segment): ?WalletTransaction
    {
        return app(ChargeWallet::class)->execute(
            $this->post->workspace->account,
            Operation::XMediaMetadataCreate,
            1,
            $this->post,
            $this->post->workspace,
            segment: $segment,
        );
    }

    private function clearPendingCreate(): void
    {
        if (! Arr::has((array) $this->post->error_context, PublishCheckpoint::X_CREATE_PENDING)) {
            return;
        }

        $this->post->writeErrorContext([], forget: [PublishCheckpoint::X_CREATE_PENDING]);
    }

    /** A create X accepts without naming the post it made cannot be found again, so it waits for a check on X. */
    private function createResponseOutcome(Response $response): ChargeOutcome
    {
        if ($response->successful() && blank($response->json('data.id'))) {
            return ChargeOutcome::Unconfirmed;
        }

        return $this->responseOutcome($response);
    }

    /** cURL stops on these before a byte of the request leaves, so X cannot have received it. */
    private function connectionOutcome(ConnectionException $exception): ChargeOutcome
    {
        $previous = $exception->getPrevious();

        if (! $previous instanceof ConnectException) {
            return ChargeOutcome::Unconfirmed;
        }

        if (collect(self::NEVER_SENT_CURL_ERRORS)->containsStrict(data_get($previous->getHandlerContext(), 'errno'))) {
            return ChargeOutcome::Failed;
        }

        return ChargeOutcome::Unconfirmed;
    }

    private function responseOutcome(Response $response): ChargeOutcome
    {
        if ($response->successful()) {
            return ChargeOutcome::Succeeded;
        }

        if ($response->serverError() || $response->requestTimeout()) {
            return ChargeOutcome::Unconfirmed;
        }

        return ChargeOutcome::Failed;
    }

    /** A refused request is refunded in place, so the next attempt of its segment pays again. */
    private function settle(?WalletTransaction $charge, ChargeOutcome $outcome, ?string $xPostId = null): void
    {
        if (blank($charge)) {
            return;
        }

        if ($outcome === ChargeOutcome::Failed) {
            app(SettleWalletChargeAction::class)->execute($charge, $outcome);

            return;
        }

        SettleWalletCharge::dispatch($charge, $outcome, xPostId: $xPostId);
    }
}
