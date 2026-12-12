<?php

declare(strict_types=1);

namespace App\Services\Social\Concerns;

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\SettleWalletCharge as SettleWalletChargeAction;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\Post;
use App\Models\WalletTransaction;
use App\Support\Social\PublishCheckpoint;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\XPublishCost;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

trait ChargesXWrites
{
    private Post $post;

    private ?string $reusableCreateKey = null;

    private function startChargingWrites(Post $post): void
    {
        $this->post = $post;
        $this->reusableCreateKey = PublishCheckpoint::xConfirmedMissingCreateKey($post->error_context);

        app(ChargeWallet::class)->assertCovers($post->workspace->account, XPublishCost::unpaidCostMicros($post), Operation::XPostCreate);
    }

    /** The marker is written with its charge, so a create nobody paid for never waits for a check on X. */
    private function chargeCreate(string $text, int $segment, string $hash, ?string $parentId): ?WalletTransaction
    {
        $key = ChargeKey::forXCreate($this->post, $segment, $hash, $parentId);

        return DB::transaction(function () use ($text, $segment, $hash, $key): ?WalletTransaction {
            $charge = $this->charge(XPublishCost::segmentOperation($text), $segment, reusesUnrefundedCharge: $key === $this->reusableCreateKey, idempotencyKey: $key);

            if (blank($charge)) {
                return null;
            }

            $this->post->writePublication([
                'error_context' => [
                    ...(array) $this->post->error_context,
                    PublishCheckpoint::X_CREATE_PENDING => ['segment' => $segment, 'hash' => $hash, 'key' => $key],
                ],
            ]);

            return $charge;
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    private function chargeAltText(int $segment): ?WalletTransaction
    {
        return $this->charge(Operation::XMediaMetadataCreate, $segment, reusesUnrefundedCharge: false);
    }

    private function charge(Operation $operation, int $segment, bool $reusesUnrefundedCharge, ?string $idempotencyKey = null): ?WalletTransaction
    {
        return app(ChargeWallet::class)->execute(
            $this->post->workspace->account,
            $operation,
            1,
            $this->post,
            $this->post->workspace,
            idempotencyKey: $idempotencyKey,
            reusesUnrefundedCharge: $reusesUnrefundedCharge,
            segment: $segment,
        );
    }

    private function clearPendingCreate(): void
    {
        if (! Arr::has((array) $this->post->error_context, PublishCheckpoint::X_CREATE_PENDING)) {
            return;
        }

        $this->post->writePublication([
            'error_context' => Arr::except((array) $this->post->error_context, PublishCheckpoint::X_CREATE_PENDING),
        ]);
    }

    /** A create X accepts without naming the post it made cannot be found again, so it waits for a check on X. */
    private function createOutcomeOf(Response $response): ChargeOutcome
    {
        if ($response->successful() && blank($response->json('data.id'))) {
            return ChargeOutcome::Unconfirmed;
        }

        return $this->outcomeOf($response);
    }

    private function outcomeOf(Response $response): ChargeOutcome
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
