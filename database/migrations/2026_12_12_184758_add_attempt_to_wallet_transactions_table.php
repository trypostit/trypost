<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->dropUnique(['idempotency_key']);
        });

        DB::table('wallet_transactions')->whereLike('idempotency_key', '%#%')->chunkById(500, function (Collection $transactions): void {
            $transactions->each(function (object $transaction): void {
                $attempt = Str::afterLast($transaction->idempotency_key, '#');

                if (! Str::isMatch('/^\d+$/', $attempt)) {
                    return;
                }

                DB::table('wallet_transactions')->where('id', $transaction->id)->update([
                    'idempotency_key' => Str::beforeLast($transaction->idempotency_key, '#'),
                    'attempt' => (int) $attempt,
                ]);
            });
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->unique(['idempotency_key', 'attempt']);
        });
    }

    public function down(): void
    {
        DB::table('wallet_transactions')->where('attempt', '>', 1)->chunkById(500, function (Collection $transactions): void {
            $transactions->each(fn (object $transaction) => DB::table('wallet_transactions')->where('id', $transaction->id)->update([
                'idempotency_key' => "{$transaction->idempotency_key}#{$transaction->attempt}",
            ]));
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropUnique(['idempotency_key', 'attempt']);
            $table->dropColumn('attempt');
            $table->unique('idempotency_key');
        });
    }
};
