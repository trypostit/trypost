<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\XReadSettlement;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\Wallet\SettleWalletCharge as SettleWalletChargeJob;
use App\Models\SocialAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Social\XResponseIds;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\XBilledResources;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;
use Throwable;

class ChargeXRead
{
    public function __construct(
        private ChargeWallet $chargeWallet,
        private SettleWalletCharge $settleWalletCharge,
    ) {}

    /**
     * Holds the most the read may cost, sends it and settles it as
     * `$settlement` says, on the day the read was sent; a read that throws is
     * refunded in full and rethrown.
     *
     * @param  Closure(): Response  $read
     *
     * @throws InsufficientBalanceException
     */
    public function send(SocialAccount $account, Operation $operation, int $quantity, Model $chargeable, Closure $read, XReadSettlement $settlement): Response
    {
        $charge = $this->hold($account, $operation, $quantity, $chargeable);
        $readAt = now('UTC');

        try {
            $response = $read();
        } catch (Throwable $exception) {
            $this->refund($charge);

            throw $exception;
        }

        $this->settle($charge, $settlement, $response, $readAt);

        return $response;
    }

    /**
     * @throws InsufficientBalanceException
     */
    private function hold(SocialAccount $account, Operation $operation, int $quantity, Model $chargeable): ?WalletTransaction
    {
        return $this->chargeWallet->execute(
            $account->workspace->account,
            $operation,
            $quantity,
            $chargeable,
            $account->workspace,
        );
    }

    /**
     * X bills a resource once per UTC day, whoever reads it. The claim and
     * the settlement share one wallet lock, so ids are never left claimed for
     * a read that was refunded. A settlement that fails never loses the
     * answer: the queue settles the read on what X returned instead.
     */
    private function settle(?WalletTransaction $charge, XReadSettlement $settlement, Response $response, CarbonInterface $readAt): void
    {
        if (blank($charge)) {
            return;
        }

        rescue(
            fn () => WalletLock::run($charge->wallet_id, function (Wallet $wallet) use ($charge, $settlement, $response, $readAt): void {
                $this->settleOn($charge, $this->unbilledCount($wallet, $charge, $settlement, $response, $readAt));
            }),
            fn () => rescue(fn () => $this->settleLater($charge, $this->returnedCount($charge, $settlement, $response))),
        );
    }

    private function settleOn(WalletTransaction $charge, int $billedCount): void
    {
        if ($billedCount >= $charge->quantity) {
            $this->settleWalletCharge->execute($charge, ChargeOutcome::Succeeded);

            return;
        }

        $this->settleWalletCharge->execute($charge, ChargeOutcome::Partial, $billedCount);
    }

    private function settleLater(WalletTransaction $charge, int $billedCount): void
    {
        if ($billedCount >= $charge->quantity) {
            SettleWalletChargeJob::dispatch($charge, ChargeOutcome::Succeeded);

            return;
        }

        SettleWalletChargeJob::dispatch($charge, ChargeOutcome::Partial, $billedCount);
    }

    private function unbilledCount(Wallet $wallet, WalletTransaction $charge, XReadSettlement $settlement, Response $response, CarbonInterface $readAt): int
    {
        if (blank($settlement->resourceType)) {
            return ($settlement->returnedQuantity)($response);
        }

        return collect(XBilledResources::claimUnbilled($wallet, $settlement->resourceType, $this->billableIds($charge, $response), $readAt))->count();
    }

    private function returnedCount(WalletTransaction $charge, XReadSettlement $settlement, Response $response): int
    {
        if (blank($settlement->resourceType)) {
            return ($settlement->returnedQuantity)($response);
        }

        return collect($this->billableIds($charge, $response))->count();
    }

    /** @return list<string> */
    private function billableIds(WalletTransaction $charge, Response $response): array
    {
        return collect(XResponseIds::of($response))->unique()->take($charge->quantity)->values()->all();
    }

    private function refund(?WalletTransaction $charge): void
    {
        if (blank($charge)) {
            return;
        }

        rescue(fn (): bool => $this->settleWalletCharge->execute($charge, ChargeOutcome::Failed));
    }
}
