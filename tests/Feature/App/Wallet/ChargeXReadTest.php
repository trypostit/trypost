<?php

declare(strict_types=1);

use App\Actions\Wallet\ChargeXRead;
use App\Actions\Wallet\RecordWalletEntry;
use App\Actions\Wallet\SettleWalletCharge;
use App\Dto\Wallet\XReadSettlement;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    Queue::fake([CheckWalletBalance::class]);
    $this->channel = SocialAccount::factory()->x()->create();
    $this->wallet = fundWalletThroughLedger($this->channel->workspace->account->wallet, 1_000_000);
});

test('a read whose settlement fails at once still returns its answer and is settled by the queue', function () {
    Http::fake(['https://api.x.test/*' => Http::response(['data' => [['id' => '1'], ['id' => '2']]])]);
    $this->app->bind(SettleWalletCharge::class, fn ($app) => new class($app->make(RecordWalletEntry::class)) extends SettleWalletCharge
    {
        public static bool $failed = false;

        public function execute(WalletTransaction $charge, ChargeOutcome $outcome, int $returnedQuantity = 0, ?string $xPostId = null, bool $skipsIfResent = false, array $paidXResources = []): bool
        {
            if (! self::$failed) {
                self::$failed = true;

                throw new RuntimeException('Deadlock.');
            }

            return parent::execute($charge, $outcome, $returnedQuantity, $xPostId, $skipsIfResent, $paidXResources);
        }
    });

    $response = app(ChargeXRead::class)->send(
        $this->channel,
        Operation::XPostRead,
        3,
        $this->channel,
        fn (): Response => Http::get('https://api.x.test/tweets'),
        XReadSettlement::onResources(XBilledResourceType::Post),
    );

    $charge = walletCharges()->sole();

    expect($response->json('data.1.id'))->toBe('2')
        ->and($charge->settled_at)->not->toBeNull()
        ->and(walletRefunds()->sole()->amount_micros)->toBe(Operation::XPostRead->priceMicros())
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - (2 * Operation::XPostRead->priceMicros()))
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
