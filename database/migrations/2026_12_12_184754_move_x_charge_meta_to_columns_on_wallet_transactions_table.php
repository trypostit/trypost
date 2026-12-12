<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array STAMPS = [
        'unconfirmed' => 'unconfirmed_at',
        'confirmed_missing' => 'confirmed_missing_at',
        'resent' => 'resent_at',
    ];

    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->unsignedSmallInteger('segment')->nullable();
            $table->string('x_post_id')->nullable();
            $table->timestamp('unconfirmed_at')->nullable();
            $table->timestamp('confirmed_missing_at')->nullable();
            $table->timestamp('resent_at')->nullable();
        });

        DB::table('wallet_transactions')->whereNotNull('meta')->chunkById(500, function (Collection $transactions): void {
            $transactions->each(function (object $transaction): void {
                $meta = (array) json_decode((string) $transaction->meta, true);
                $movedKeys = ['segment', 'x_post_id', ...collect(self::STAMPS)->keys()->all()];

                if (! Arr::hasAny($meta, $movedKeys)) {
                    return;
                }

                $columns = [
                    'segment' => data_get($meta, 'segment'),
                    'x_post_id' => data_get($meta, 'x_post_id'),
                ];

                foreach (self::STAMPS as $key => $column) {
                    $columns[$column] = data_get($meta, $key) === true ? now() : null;
                }

                DB::table('wallet_transactions')->where('id', $transaction->id)->update([
                    ...$columns,
                    'meta' => $this->encode(Arr::except($meta, $movedKeys)),
                ]);
            });
        });
    }

    public function down(): void
    {
        DB::table('wallet_transactions')
            ->where(fn (Builder $query): Builder => $query
                ->whereNotNull('segment')
                ->orWhereNotNull('x_post_id')
                ->orWhereNotNull('unconfirmed_at')
                ->orWhereNotNull('confirmed_missing_at')
                ->orWhereNotNull('resent_at'))
            ->chunkById(500, function (Collection $transactions): void {
                $transactions->each(function (object $transaction): void {
                    $meta = (array) json_decode((string) $transaction->meta, true);

                    $meta = [
                        ...$meta,
                        ...Arr::whereNotNull(['segment' => $transaction->segment, 'x_post_id' => $transaction->x_post_id]),
                    ];

                    foreach (self::STAMPS as $key => $column) {
                        if (filled($transaction->{$column})) {
                            $meta[$key] = true;
                        }
                    }

                    DB::table('wallet_transactions')->where('id', $transaction->id)->update(['meta' => $this->encode($meta)]);
                });
            });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropColumn(['segment', 'x_post_id', 'unconfirmed_at', 'confirmed_missing_at', 'resent_at']);
        });
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function encode(array $meta): ?string
    {
        if (blank($meta)) {
            return null;
        }

        return json_encode($meta);
    }
};
