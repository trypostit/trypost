<?php

declare(strict_types=1);

namespace App\Console\Commands\Scripts;

use App\Actions\Analytics\MoveAnalyticsIdentity;
use App\Actions\Post\DeleteChannelPosts;
use App\Actions\Post\Queue\ReflowChannelQueue;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Pinterest's Socialite provider reported the username as the user id before
 * 5.0, and a username can change hands. A channel still stored by its username
 * takes its stable account id, read with its own token, with its analytics; a
 * channel that is not connected cannot be read, so it is disconnected and its
 * owner connects it again.
 */
#[Signature('social:adopt-pinterest-account-ids
    {--force : Run without confirmation in production}
    {--dry-run : List the channels without changing anything}')]
#[Description('Move Pinterest channels stored by their username to their account id, and disconnect those that cannot be read')]
class AdoptPinterestAccountIdsCommand extends Command
{
    use ConfirmableTrait;

    public function handle(): int
    {
        $channels = SocialAccount::query()
            ->where('platform', Platform::Pinterest)
            ->get()
            ->reject(fn (SocialAccount $channel): bool => Str::isMatch('/^\d+$/', (string) $channel->platform_user_id));

        if ($channels->isEmpty()) {
            $this->info('No Pinterest channel is stored by its username.');

            return self::SUCCESS;
        }

        [$connected, $notConnected] = $channels->partition(fn (SocialAccount $channel): bool => $channel->status === Status::Connected);

        if ($this->option('dry-run')) {
            $this->info("{$connected->count()} connected channel(s) to move to their account id, {$notConnected->count()} other channel(s) to disconnect.");

            return self::SUCCESS;
        }

        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        $moved = $connected->filter(fn (SocialAccount $channel): bool => $this->adoptAccountId($channel))->count();
        $disconnected = $notConnected->each(fn (SocialAccount $channel) => $this->disconnect($channel))->count();
        $skipped = $connected->count() - $moved;

        $this->info("Moved {$moved} channel(s) to their account id and disconnected {$disconnected}. {$skipped} could not be moved (Pinterest did not answer, or another channel of the workspace holds the account); run the command again later.");

        return self::SUCCESS;
    }

    private function adoptAccountId(SocialAccount $channel): bool
    {
        try {
            $response = Http::withToken($channel->access_token)
                ->get(config('trypost.platforms.pinterest.api').'/user_account');
        } catch (ConnectionException) {
            return false;
        }

        $accountId = (string) $response->json('id');

        if ($response->failed() || blank($accountId)) {
            return false;
        }

        $username = (string) $channel->platform_user_id;

        try {
            DB::transaction(function () use ($channel, $accountId, $username): void {
                $channel->platform_user_id = $accountId;
                SocialAccount::withoutTimestamps(fn () => $channel->saveQuietly());

                app(MoveAnalyticsIdentity::class)->handle($channel, $username);
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function disconnect(SocialAccount $channel): void
    {
        ReflowChannelQueue::withLock([$channel->id], fn () => DB::transaction(function () use ($channel): void {
            DeleteChannelPosts::forAccount($channel);

            $channel->delete();
        }));
    }
}
