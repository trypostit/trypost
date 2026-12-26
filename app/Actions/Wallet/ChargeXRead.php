<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use App\Exceptions\Wallet\InsufficientBalanceException;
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
     * Holds the most the read may cost, sends it and settles it on the
     * resources X returned that this wallet has not paid for on the day the
     * read was sent; a read that throws is refunded in full and rethrown.
     *
     * @param  Closure(): Response  $read
     *
     * @throws InsufficientBalanceException
     */
    public function send(SocialAccount $account, Operation $operation, XBilledResourceType $type, int $quantity, Model $chargeable, Closure $read): Response
    {
        $charge = $this->hold($account, $operation, $quantity, $chargeable);
        $readAt = now('UTC');

        try {
            $response = $read();
        } catch (Throwable $exception) {
            $this->refund($charge);

            throw $exception;
        }

        $this->settleOnResources($charge, $type, XResponseIds::of($response), $readAt);

        return $response;
    }

    /**
     * @throws InsufficientBalanceException
     */
    public function hold(SocialAccount $account, Operation $operation, int $quantity, Model $chargeable): ?WalletTransaction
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
     * a read that was refunded.
     *
     * @param  list<string>  $resourceIds
     */
    private function settleOnResources(?WalletTransaction $charge, XBilledResourceType $type, array $resourceIds, CarbonInterface $readAt): void
    {
        if (blank($charge)) {
            return;
        }

        WalletLock::run($charge->wallet_id, function (Wallet $wallet) use ($charge, $type, $resourceIds, $readAt): void {
            $billable = collect($resourceIds)->unique()->take($charge->quantity)->values()->all();
            $unbilledCount = collect(XBilledResources::claimUnbilled($wallet, $type, $billable, $readAt))->count();

            if ($unbilledCount >= $charge->quantity) {
                $this->settleWalletCharge->execute($charge, ChargeOutcome::Succeeded);

                return;
            }

            $this->settleWalletCharge->execute($charge, ChargeOutcome::Partial, $unbilledCount);
        });
    }

    private function refund(?WalletTransaction $charge): void
    {
        if (blank($charge)) {
            return;
        }

        rescue(fn (): bool => $this->settleWalletCharge->execute($charge, ChargeOutcome::Failed));
    }
}
